<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Core\Support\Period;
use App\Modules\DriverAccount\Enums\TransactionType;
use App\Modules\DriverAccount\Models\DriverTransaction;
use App\Modules\Expense\Enums\ExpenseGroup;
use App\Modules\Financing\Services\DebtSchedule;
use App\Modules\Fleet\Enums\DriverStatus;
use App\Modules\Fleet\Enums\VehicleStatus;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;
use App\Modules\Maintenance\Services\AlertService;
use App\Modules\Payroll\Models\DriverPayroll;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Indicateurs et séries du tableau de bord du propriétaire / gestionnaire. */
class DashboardService
{
    private const DAYS = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];

    public function __construct(private FinanceSummary $summary, private AlertService $alerts) {}

    public function build(Period $period, array $filters = [], ?User $user = null): array
    {
        $today = CarbonImmutable::today();
        $month = $this->summary->totals($period->startDate(), $period->endDate(), $filters);
        $day = $this->summary->totals($today->toDateString(), $today->toDateString(), $filters);

        $vehicles = Vehicle::where('status', '!=', VehicleStatus::Sold)->get();
        $perVehicle = $this->summary->perVehicle($period->startDate(), $period->endDate());
        $perDriver = $this->summary->perDriver($period->startDate(), $period->endDate());

        return [
            'period' => $period->key(),
            'period_label' => $period->label(),
            'kpis' => [
                'vehicles_total' => $vehicles->count(),
                'vehicles_active' => $vehicles->where('status', VehicleStatus::Active)->count(),
                'vehicles_down' => $vehicles->filter(fn ($v) => $v->status->isDowntime())->count(),
                'drivers_active' => Driver::where('status', DriverStatus::Active)->count(),
                'revenue_today' => $day['revenue'],
                'revenue_month' => $month['revenue'],
                'remitted_month' => $month['remitted'],
                'outstanding_revenue' => $month['outstanding'],
                'expenses_month' => $month['expenses'],
                'commission_month' => $month['commission'],
                'owner_share_month' => $month['owner_share'],
                'owner_result' => $month['owner_result'],
                'margin' => $month['margin'],
                'advances_month' => $this->advancesBetween($period->startDate(), $period->endDate(), $filters['driver_id'] ?? null),
                'debts_total' => $this->debtsTotal($filters['driver_id'] ?? null),
                'commissions_unpaid' => (int) DriverPayroll::query()
                    ->when($filters['driver_id'] ?? null, fn ($q, $id) => $q->where('driver_id', $id))
                    ->get()->sum(fn ($p) => $p->remaining()),
                'pending_declarations' => $month['pending_declarations'],
                // Dettes de l'entreprise envers ses créanciers (hors résultat : le capital n'est pas une charge).
                'business_debts_total' => app(DebtSchedule::class)->totalRemaining(),
                'business_debts_due_month' => app(DebtSchedule::class)->dueBetween($period->startDate(), $period->endDate()),
            ],
            'charts' => [
                'revenue_7_days' => $this->lastSevenDays($today, $filters),
                'weekly' => $this->weekly($period, $filters),
                'monthly' => $this->monthly($period, $filters),
                'expenses_by_group' => collect(ExpenseGroup::cases())->map(fn ($g) => [
                    'group' => $g->value,
                    'label' => $g->label(),
                    'total' => (int) ($this->summary->expensesByGroup($period->startDate(), $period->endDate(), $filters)[$g->value] ?? 0),
                ])->filter(fn ($r) => $r['total'] > 0)->values(),
                'advances_repayments' => $this->advancesVsRepayments($period, $filters['driver_id'] ?? null),
            ],
            'top_vehicles' => $vehicles->map(fn ($v) => [
                'id' => $v->id,
                'plate_number' => $v->plate_number,
                'label' => "{$v->brand} {$v->model}",
                'status' => $v->status->value,
                'status_label' => $v->status->label(),
                ...($perVehicle[$v->id] ?? ['revenue' => 0, 'commission' => 0, 'owner_share' => 0, 'expenses' => 0, 'owner_result' => 0, 'outstanding' => 0, 'remitted' => 0]),
            ])->sortByDesc('owner_result')->values(),
            'top_drivers' => Driver::withTrashed()->whereIn('id', $perDriver->keys())->get()->map(fn ($d) => [
                'id' => $d->id,
                'name' => $d->fullName(),
                ...$perDriver[$d->id],
            ])->sortByDesc('revenue')->values(),
            'alerts' => ($user ? $this->alerts->forUser($user) : $this->alerts->all())->take(10)->values(),
            'alerts_hidden' => $user ? DB::table('alert_dismissals')->where('user_id', $user->id)->count() : 0,
        ];
    }

    /** Somme des dettes positives de tous les chauffeurs (calcul SQL). */
    public function debtsTotal(?int $driverId = null): int
    {
        $debits = array_map(fn ($t) => "'{$t->value}'", array_filter(TransactionType::cases(), fn ($t) => $t->isDebit()));
        $balances = DriverTransaction::query()->effective()
            ->when($driverId, fn ($q) => $q->where('driver_id', $driverId))
            ->groupBy('driver_id')
            ->select('driver_id', DB::raw('SUM(CASE WHEN type IN ('.implode(',', $debits).') THEN amount ELSE -amount END) as balance'))
            ->toBase()->get();

        return (int) $balances->sum(fn ($b) => max(0, (int) $b->balance));
    }

    public function advancesBetween(string $from, string $to, ?int $driverId = null): int
    {
        return (int) DriverTransaction::effective()->whereIn('type', [TransactionType::Advance, TransactionType::Loan])
            ->whereBetween('date', [$from, $to])
            ->when($driverId, fn ($q) => $q->where('driver_id', $driverId))
            ->sum('amount');
    }

    private function lastSevenDays(CarbonImmutable $today, array $filters): array
    {
        $from = $today->subDays(6);
        $series = $this->summary->dailyRevenue($from->toDateString(), $today->toDateString(), $filters);
        $previous = (int) $this->summary->dailyRevenue($from->subDays(7)->toDateString(), $from->subDay()->toDateString(), $filters)->sum();
        $total = (int) $series->sum();

        return [
            'total' => $total,
            'change' => $previous > 0 ? round(($total - $previous) / $previous * 100, 1) : null,
            'points' => collect(range(0, 6))->map(function ($i) use ($from, $series) {
                $date = $from->addDays($i);

                return ['date' => $date->toDateString(), 'label' => self::DAYS[$date->dayOfWeekIso - 1], 'value' => (int) ($series[$date->toDateString()] ?? 0)];
            }),
        ];
    }

    /** Recettes vs dépenses par semaine du mois (Sem. 1 = jours 1 à 7…). */
    private function weekly(Period $period, array $filters): Collection
    {
        $revenue = $this->summary->dailyRevenue($period->startDate(), $period->endDate(), $filters);
        $expenses = $this->summary->dailyExpenses($period->startDate(), $period->endDate(), $filters);
        $week = fn ($date) => intdiv((int) substr($date, 8, 2) - 1, 7) + 1;
        $weeks = intdiv($period->end()->day - 1, 7) + 1;

        return collect(range(1, $weeks))->map(fn ($w) => [
            'label' => "Sem. {$w}",
            'revenue' => (int) $revenue->filter(fn ($v, $d) => $week($d) === $w)->sum(),
            'expenses' => (int) $expenses->filter(fn ($v, $d) => $week($d) === $w)->sum(),
        ]);
    }

    /** Six derniers mois : recettes, dépenses, résultat propriétaire. */
    private function monthly(Period $period, array $filters): Collection
    {
        return collect(range(5, 0))->map(function ($back) use ($period, $filters) {
            $p = $period;
            for ($i = 0; $i < $back; $i++) {
                $p = $p->previous();
            }
            $t = $this->summary->totals($p->startDate(), $p->endDate(), $filters);

            return [
                'period' => $p->key(),
                'label' => ucfirst($p->start->locale('fr')->translatedFormat('M')),
                'revenue' => $t['revenue'],
                'expenses' => $t['expenses'],
                'commission' => $t['commission'],
                'result' => $t['owner_result'],
            ];
        });
    }

    private function advancesVsRepayments(Period $period, ?int $driverId): Collection
    {
        return collect(range(5, 0))->map(function ($back) use ($period, $driverId) {
            $p = $period;
            for ($i = 0; $i < $back; $i++) {
                $p = $p->previous();
            }
            $base = DriverTransaction::effective()->whereBetween('date', [$p->startDate(), $p->endDate()])
                ->when($driverId, fn ($q) => $q->where('driver_id', $driverId));

            return [
                'period' => $p->key(),
                'label' => ucfirst($p->start->locale('fr')->translatedFormat('M')),
                'advances' => (int) (clone $base)->whereIn('type', [TransactionType::Advance, TransactionType::Loan])->sum('amount'),
                'repayments' => (int) (clone $base)->whereIn('type', [TransactionType::Repayment, TransactionType::PayrollDeduction])->sum('amount'),
            ];
        });
    }
}
