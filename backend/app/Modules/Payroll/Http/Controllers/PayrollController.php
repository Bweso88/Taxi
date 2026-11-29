<?php

namespace App\Modules\Payroll\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\Period;
use App\Modules\Core\Support\PeriodLock;
use App\Modules\DriverAccount\Services\DriverLedger;
use App\Modules\Fleet\Enums\PaymentMethod;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Payroll\Actions\CancelPayment;
use App\Modules\Payroll\Actions\CloseMonth;
use App\Modules\Payroll\Actions\RecordPayment;
use App\Modules\Payroll\Actions\ValidatePayroll;
use App\Modules\Payroll\Http\Requests\PaymentRequest;
use App\Modules\Payroll\Http\Resources\PaymentResource;
use App\Modules\Payroll\Http\Resources\PayrollResource;
use App\Modules\Payroll\Models\DriverPayment;
use App\Modules\Payroll\Models\DriverPayroll;
use App\Modules\Payroll\Models\MonthlyClosure;
use App\Modules\Payroll\Services\PayrollCalculator;
use App\Modules\Revenue\Models\DailyRevenue;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

class PayrollController extends Controller
{
    /**
     * Rémunérations du mois : rémunération validée si elle existe, sinon calcul prévisionnel,
     * pour chaque chauffeur ayant une activité ou une dette.
     */
    public function index(Request $request, PayrollCalculator $calculator, DriverLedger $ledger): JsonResponse
    {
        $this->authorize('viewAny', DriverPayroll::class);
        $period = Period::fromString($request->string('period', Period::current()->key()));

        $payrolls = DriverPayroll::with('driver', 'payments')->where('period', $period->startDate())->get()->keyBy('driver_id');
        $activeIds = DailyRevenue::active()->between($period->startDate(), $period->endDate())->distinct()->pluck('driver_id');

        $drivers = Driver::withTrashed()->whereIn('id', $activeIds->merge($payrolls->keys())->unique())->orderBy('last_name')->get();

        $rows = $drivers->map(function (Driver $driver) use ($payrolls, $calculator, $period) {
            $payroll = $payrolls->get($driver->id);

            return $payroll
                ? ['driver' => ['id' => $driver->id, 'name' => $driver->fullName()], 'validated' => true, 'payroll' => PayrollResource::make($payroll)]
                : ['driver' => ['id' => $driver->id, 'name' => $driver->fullName()], 'validated' => false, 'preview' => $calculator->compute($driver, $period)->toArray()];
        });

        $net = fn ($r) => $r['validated'] ? $r['payroll']->net_amount : $r['preview']['net'];
        $remaining = fn ($r) => $r['validated'] ? $r['payroll']->remaining() : $r['preview']['net'];

        return response()->json([
            'data' => $rows->values(),
            'summary' => [
                'period' => $period->key(),
                'period_label' => $period->label(),
                'is_closed' => PeriodLock::isClosed($period),
                'can_close' => $period->hasEnded() && ! PeriodLock::isClosed($period),
                'commission_total' => $rows->sum(fn ($r) => $r['validated'] ? $r['payroll']->commission_amount : $r['preview']['commission']),
                'deductions_total' => $rows->sum(fn ($r) => $r['validated'] ? $r['payroll']->deductions_amount : $r['preview']['deductions']),
                'net_total' => $rows->sum($net),
                'remaining_total' => $rows->sum($remaining),
                'to_validate' => $rows->where('validated', false)->count(),
            ],
        ]);
    }

    /** Calcul détaillé (prévisionnel ou validé) pour un chauffeur. */
    public function preview(Request $request, PayrollCalculator $calculator): JsonResponse
    {
        $this->authorize('viewAny', DriverPayroll::class);
        $data = $request->validate(['driver_id' => ['required', 'exists:drivers,id'], 'period' => ['required', 'date_format:Y-m']]);
        $period = Period::fromString($data['period']);
        $driver = Driver::withTrashed()->findOrFail($data['driver_id']);
        $payroll = DriverPayroll::with('payments', 'driver', 'validator')->where('driver_id', $driver->id)->where('period', $period->startDate())->first();

        return response()->json([
            'validated' => $payroll !== null,
            'payroll' => $payroll ? PayrollResource::make($payroll) : null,
            'preview' => $payroll ? null : $calculator->compute($driver, $period)->toArray(),
        ]);
    }

    public function validatePayroll(Request $request, ValidatePayroll $validate): PayrollResource
    {
        $this->authorize('validate', DriverPayroll::class);
        $data = $request->validate(['driver_id' => ['required', 'exists:drivers,id'], 'period' => ['required', 'date_format:Y-m']]);
        $payroll = $validate(Driver::withTrashed()->findOrFail($data['driver_id']), Period::fromString($data['period']), $request->user());

        return PayrollResource::make($payroll->load('driver', 'payments'));
    }

    public function history(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DriverPayroll::class);

        return PayrollResource::collection(DriverPayroll::with('driver', 'payments')
            ->when($request->integer('driver_id'), fn ($q, $id) => $q->where('driver_id', $id))
            ->latest('period')->paginate(50));
    }

    public function pay(PaymentRequest $request, DriverPayroll $payroll, RecordPayment $record): PaymentResource
    {
        $this->authorize('pay', DriverPayroll::class);
        $payment = $record($payroll, $request->integer('amount'), PaymentMethod::from($request->input('method')), $request->input('paid_on'), $request->input('reference'), $request->user());

        return PaymentResource::make($payment->load('driver', 'payroll'));
    }

    public function payments(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DriverPayroll::class);

        return PaymentResource::collection(DriverPayment::with('driver', 'payroll')
            ->when($request->integer('driver_id'), fn ($q, $id) => $q->where('driver_id', $id))
            ->latest('paid_on')->latest('id')->paginate(50));
    }

    public function cancelPayment(Request $request, DriverPayment $payment, CancelPayment $cancel): PaymentResource
    {
        $this->authorize('pay', DriverPayroll::class);
        $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        $cancel($payment, $request->input('reason'), $request->user());

        return PaymentResource::make($payment->load('driver', 'payroll'));
    }

    /** Lien temporaire (30 min) vers le reçu PDF, ouvrable dans un navigateur sans jeton. */
    public function receiptLink(Request $request, DriverPayment $payment): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->isStaff() || $user->driver?->id === $payment->driver_id, 403);

        return response()->json(['url' => URL::temporarySignedRoute('payments.receipt', now()->addMinutes(30), ['payment' => $payment->id])]);
    }

    public function receipt(DriverPayment $payment): Response
    {
        $payment->load('driver', 'payroll', 'recorder');

        return Pdf::loadView('pdf.receipt', ['payment' => $payment])->download("recu-{$payment->receipt_number}.pdf");
    }

    public function closures(): JsonResponse
    {
        $this->authorize('viewAny', DriverPayroll::class);

        return response()->json(['data' => MonthlyClosure::with('closer')->latest('period')->get()->map(fn ($c) => [
            'period' => $c->period->format('Y-m'),
            'period_label' => Period::fromString($c->period->format('Y-m'))->label(),
            'closed_at' => $c->closed_at->toIso8601String(),
            'closed_by' => $c->closer?->name,
            'summary' => $c->summary,
        ])]);
    }

    public function close(Request $request, CloseMonth $close): JsonResponse
    {
        $this->authorize('close', DriverPayroll::class);
        $request->validate(['period' => ['required', 'date_format:Y-m']]);
        $closure = $close(Period::fromString($request->input('period')), $request->user());

        return response()->json(['data' => ['period' => $closure->period->format('Y-m'), 'summary' => $closure->summary]], 201);
    }
}
