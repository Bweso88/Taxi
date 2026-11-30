<?php

namespace App\Modules\Financing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\PeriodLock;
use App\Modules\Financing\Actions\RecordBusinessDebt;
use App\Modules\Financing\Actions\RecordDebtPayment;
use App\Modules\Financing\Http\Requests\BusinessDebtRequest;
use App\Modules\Financing\Models\BusinessDebt;
use App\Modules\Financing\Models\DebtPayment;
use App\Modules\Financing\Services\DebtSchedule;
use App\Modules\Fleet\Enums\PaymentMethod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Créanciers de l'entreprise : dettes, échéanciers, remboursements. */
class BusinessDebtController extends Controller
{
    public function __construct(private DebtSchedule $schedule) {}

    public function index(): JsonResponse
    {
        $this->authorize('viewAny', BusinessDebt::class);
        $debts = BusinessDebt::with('vehicle')->active()->latest('started_on')->get()->map(fn ($d) => $this->schedule->summary($d));
        $month = [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()];

        return response()->json([
            'data' => $debts->sortBy(fn ($d) => [$d['status'] === 'repaid' ? 1 : 0, $d['next_installment']['due_on'] ?? '9999'])->values(),
            'summary' => [
                'remaining' => $debts->sum('remaining'),
                'paid' => $debts->sum('paid'),
                'overdue' => $debts->sum('overdue_amount'),
                'due_this_month' => $this->schedule->dueBetween(...$month),
                'creditors' => $debts->where('status', '!=', 'repaid')->pluck('creditor')->unique()->count(),
            ],
        ]);
    }

    public function show(BusinessDebt $debt): JsonResponse
    {
        $this->authorize('viewAny', BusinessDebt::class);
        $debt->load('vehicle');

        return response()->json(['data' => [
            ...$this->schedule->summary($debt),
            'installments' => $this->schedule->installments($debt),
            'payments' => $debt->payments()->get()->map(fn (DebtPayment $p) => [
                'id' => $p->id,
                'paid_on' => $p->paid_on->toDateString(),
                'amount' => $p->amount,
                'method_label' => $p->method->label(),
                'reference' => $p->reference,
                'status' => $p->isCancelled() ? 'cancelled' : 'paid',
            ]),
        ]]);
    }

    public function store(BusinessDebtRequest $request, RecordBusinessDebt $record): JsonResponse
    {
        $this->authorize('manage', BusinessDebt::class);
        $debt = $record($request->validated(), $request->user());

        return $this->show($debt)->setStatusCode(201);
    }

    public function pay(Request $request, BusinessDebt $debt, RecordDebtPayment $record): JsonResponse
    {
        $this->authorize('manage', BusinessDebt::class);
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:80'],
        ]);
        $record($debt, $data, $request->user());

        return $this->show($debt)->setStatusCode(201);
    }

    public function cancelPayment(Request $request, DebtPayment $payment): JsonResponse
    {
        $this->authorize('manage', BusinessDebt::class);
        $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        if ($payment->isCancelled()) {
            throw ValidationException::withMessages(['payment' => 'Ce remboursement est déjà annulé.']);
        }
        PeriodLock::assertOpen($payment->paid_on, field: 'paid_on');
        $payment->cancel($request->user(), $request->input('reason'));

        return $this->show($payment->debt);
    }

    /** Annulation d'une dette saisie par erreur (sans remboursement enregistré). */
    public function cancel(Request $request, BusinessDebt $debt): JsonResponse
    {
        $this->authorize('manage', BusinessDebt::class);
        $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        if ($debt->payments()->active()->exists()) {
            throw ValidationException::withMessages(['debt' => 'Des remboursements existent : annulez-les d\'abord.']);
        }
        $debt->cancel($request->user(), $request->input('reason'));

        return response()->json(['data' => ['id' => $debt->id, 'status' => 'cancelled']]);
    }
}
