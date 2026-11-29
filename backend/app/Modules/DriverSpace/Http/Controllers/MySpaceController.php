<?php

namespace App\Modules\DriverSpace\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\Period;
use App\Modules\DriverAccount\Actions\RecordTransaction;
use App\Modules\DriverAccount\Enums\TransactionStatus;
use App\Modules\DriverAccount\Enums\TransactionType;
use App\Modules\DriverAccount\Http\Requests\TransactionRequest;
use App\Modules\DriverAccount\Http\Resources\TransactionResource;
use App\Modules\DriverAccount\Services\DriverLedger;
use App\Modules\Fleet\Http\Resources\DriverResource;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Maintenance\Enums\MaintenanceType;
use App\Modules\Maintenance\Models\MaintenanceRecord;
use App\Modules\Payroll\Http\Resources\PaymentResource;
use App\Modules\Payroll\Http\Resources\PayrollResource;
use App\Modules\Payroll\Models\DriverPayroll;
use App\Modules\Payroll\Services\PayrollCalculator;
use App\Modules\Revenue\Actions\RecordRevenue;
use App\Modules\Revenue\Enums\RevenueStatus;
use App\Modules\Revenue\Http\Requests\RevenueRequest;
use App\Modules\Revenue\Http\Resources\RevenueResource;
use App\Modules\Revenue\Models\DailyRevenue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Espace chauffeur : uniquement ses propres données (le chauffeur est déduit du jeton,
 * jamais d'un paramètre de requête).
 */
class MySpaceController extends Controller
{
    public function __construct(private PayrollCalculator $calculator, private DriverLedger $ledger) {}

    public function dashboard(Request $request): JsonResponse
    {
        $driver = $this->driver($request);
        $period = Period::current();
        $revenues = DailyRevenue::active()->where('driver_id', $driver->id)->between($period->startDate(), $period->endDate())->get();
        $payroll = $this->payrollData($driver, $period);
        $summary = $this->ledger->summary($driver);

        return response()->json(['data' => [
            'driver' => DriverResource::make($driver->load('currentAssignment.vehicle')),
            'period' => $period->key(),
            'period_label' => $period->label(),
            'revenue_today' => (int) $revenues->filter(fn ($r) => $r->date->isToday())->sum('amount'),
            'revenue_month' => (int) $revenues->where('status', RevenueStatus::Validated)->sum('amount'),
            'declared_today' => $revenues->contains(fn ($r) => $r->date->isToday()),
            'payroll' => $payroll,
            'payments_month' => (int) $driver->payments()->active()->whereBetween('paid_on', [$period->startDate(), $period->endDate()])->sum('amount'),
            'advances_month' => (int) $driver->transactions()->effective()->whereIn('type', [TransactionType::Advance, TransactionType::Loan])
                ->whereBetween('date', [$period->startDate(), $period->endDate()])->sum('amount'),
            'debt_remaining' => max(0, $summary['balance']),
            'recent' => $this->recentMovements($driver),
        ]]);
    }

    public function revenues(Request $request): JsonResponse
    {
        $driver = $this->driver($request);
        $period = Period::fromString($request->string('period', Period::current()->key()));
        $revenues = DailyRevenue::with('vehicle', 'driver')->active()->where('driver_id', $driver->id)
            ->between($period->startDate(), $period->endDate())->latest('date')->get();
        $validated = $revenues->where('status', RevenueStatus::Validated);

        return response()->json([
            'data' => RevenueResource::collection($revenues),
            'summary' => [
                'period' => $period->key(),
                'period_label' => $period->label(),
                'total' => (int) $validated->sum('amount'),
                'driver_share' => (int) $validated->sum(fn ($r) => $r->commission()),
                'outstanding' => (int) $validated->whereNull('shortfall_transferred_at')->sum(fn ($r) => $r->outstanding()),
                'commission_rate' => $driver->effectiveCommissionRate(),
                'pending' => $revenues->where('status', RevenueStatus::Declared)->count(),
            ],
        ]);
    }

    /** Déclaration de la recette du jour par le chauffeur (à valider par le gestionnaire). */
    public function declare(RevenueRequest $request, RecordRevenue $record): RevenueResource
    {
        $driver = $this->driver($request);
        $assignment = $driver->currentAssignment;
        if (! $assignment) {
            throw ValidationException::withMessages(['vehicle_id' => 'Aucun véhicule ne vous est affecté. Contactez le gestionnaire.']);
        }

        $revenue = $record([...$request->validated(), 'vehicle_id' => $assignment->vehicle_id, 'driver_id' => $driver->id], $request->user(), RevenueStatus::Declared);

        return RevenueResource::make($revenue->load('vehicle', 'driver'));
    }

    public function finances(Request $request): JsonResponse
    {
        $driver = $this->driver($request);
        $period = Period::fromString($request->string('period', Period::current()->key()));

        $items = $this->ledger->allocation($driver)->sortByDesc(fn ($i) => $i['transaction']->date->toDateString())->values()
            ->map(function ($i) {
                $t = $i['transaction'];
                $t->repaid = $i['repaid'];
                $t->remaining = $i['remaining'];

                return TransactionResource::make($t->load('driver'));
            });

        return response()->json(['data' => [
            'period' => $period->key(),
            'period_label' => $period->label(),
            'commission_rate' => $driver->effectiveCommissionRate(),
            'payroll' => $this->payrollData($driver, $period),
            'debts' => $items->take(20),
            'debt_remaining' => max(0, $this->ledger->balance($driver)),
            'requests' => TransactionResource::collection($driver->transactions()->with('driver')->active()
                ->whereIn('status', [TransactionStatus::Requested, TransactionStatus::Rejected])->latest()->limit(10)->get()),
            'payments' => PaymentResource::collection($driver->payments()->with('driver', 'payroll')->active()->limit(20)->get()),
            'payrolls' => PayrollResource::collection($driver->payrolls()->with('driver')->limit(12)->get()),
        ]]);
    }

    public function requestAdvance(TransactionRequest $request, RecordTransaction $record): TransactionResource
    {
        $driver = $this->driver($request);

        return TransactionResource::make($record($driver, [...$request->validated(), 'date' => now()->toDateString()], $request->user())->load('driver'));
    }

    public function vehicle(Request $request): JsonResponse
    {
        $driver = $this->driver($request);
        $vehicle = $driver->currentAssignment?->vehicle;
        if (! $vehicle) {
            return response()->json(['data' => null]);
        }
        $oil = MaintenanceRecord::where('vehicle_id', $vehicle->id)->where('type', MaintenanceType::OilChange)->latest('performed_on')->first();

        return response()->json(['data' => [
            'id' => $vehicle->id,
            'plate_number' => $vehicle->plate_number,
            'brand' => $vehicle->brand,
            'model' => $vehicle->model,
            'mileage' => $vehicle->mileage,
            'status' => $vehicle->status->value,
            'status_label' => $vehicle->status->label(),
            'next_oil_change_km' => $oil?->next_due_mileage !== null ? $oil->next_due_mileage - $vehicle->mileage : null,
            'next_oil_change_on' => $oil?->next_due_on?->toDateString(),
        ]]);
    }

    private function driver(Request $request): Driver
    {
        $driver = $request->user()->driver;
        abort_unless($request->user()->isDriver() && $driver, 403, 'Espace réservé aux chauffeurs.');

        return $driver;
    }

    /** Fiche de paie : validée si elle existe, sinon estimation en cours de mois. */
    private function payrollData(Driver $driver, Period $period): array
    {
        $payroll = DriverPayroll::with('payments', 'driver')->where('driver_id', $driver->id)->where('period', $period->startDate())->first();
        if ($payroll) {
            return ['validated' => true, ...PayrollResource::make($payroll)->resolve()];
        }
        $b = $this->calculator->compute($driver, $period)->toArray();

        return ['validated' => false, 'gross_revenue' => $b['gross_revenue'], 'commission' => $b['commission'], 'deductions' => $b['deductions'],
            'net' => $b['net'], 'paid' => 0, 'remaining' => $b['net'], 'carried_debt' => $b['carried_debt'], 'details' => $b];
    }

    private function recentMovements(Driver $driver): array
    {
        $revenues = DailyRevenue::active()->where('driver_id', $driver->id)->latest('date')->limit(5)->get()->map(fn ($r) => [
            'kind' => 'revenue', 'date' => $r->date->toDateString(), 'label' => 'Recette '.($r->status === RevenueStatus::Declared ? 'déclarée' : 'remise'),
            'detail' => $r->outstanding() > 0 ? 'Reste '.number_format($r->outstanding(), 0, ',', ' ').' FCFA' : null,
            'amount' => $r->amount, 'status' => $r->status->value, 'status_label' => $r->status->label(),
        ]);
        $payments = $driver->payments()->active()->limit(5)->get()->map(fn ($p) => [
            'kind' => 'payment', 'date' => $p->paid_on->toDateString(), 'label' => 'Paiement reçu', 'detail' => $p->method->label(),
            'amount' => $p->amount, 'status' => 'paid', 'status_label' => 'Payé',
        ]);
        $advances = $driver->transactions()->active()->whereIn('type', [TransactionType::Advance, TransactionType::Loan])->latest('date')->limit(5)->get()->map(fn ($t) => [
            'kind' => 'advance', 'date' => $t->date->toDateString(), 'label' => $t->type->label(), 'detail' => $t->reason,
            'amount' => $t->amount, 'status' => $t->status->value, 'status_label' => $t->status->label(),
        ]);

        return $revenues->concat($payments)->concat($advances)->sortByDesc('date')->values()->take(8)->all();
    }
}
