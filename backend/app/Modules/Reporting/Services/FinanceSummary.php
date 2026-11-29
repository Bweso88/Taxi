<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Core\Support\Money;
use App\Modules\Expense\Models\Expense;
use App\Modules\Revenue\Enums\RevenueStatus;
use App\Modules\Revenue\Models\DailyRevenue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Point unique de calcul des agrégats financiers (tableau de bord, fiches, rapports, clôture).
 *
 *   Commission chauffeur  = Σ recettes validées × taux (taux historisé sur chaque recette)
 *   Part propriétaire     = recettes − commission
 *   Résultat propriétaire = part propriétaire − dépenses d'exploitation
 *
 * Les avances et prêts ne sont pas des dépenses : ils n'apparaissent pas ici.
 */
class FinanceSummary
{
    /**
     * @param  array{vehicle_id?: int|null, driver_id?: int|null}  $filters
     */
    public function totals(string $from, string $to, array $filters = []): array
    {
        $groups = $this->revenueGroups($from, $to, $filters, ['driver_id', 'commission_rate']);
        $revenue = (int) $groups->sum('revenue');
        $commission = $this->commissionOf($groups);
        $expenses = $this->expenseQuery($from, $to, $filters)->sum('amount');
        $ownerShare = $revenue - $commission;
        $result = $ownerShare - (int) $expenses;

        $pending = DailyRevenue::active()->between($from, $to)->where('status', RevenueStatus::Declared)
            ->when($filters['vehicle_id'] ?? null, fn ($q, $id) => $q->where('vehicle_id', $id))
            ->when($filters['driver_id'] ?? null, fn ($q, $id) => $q->where('driver_id', $id));

        return [
            'from' => $from,
            'to' => $to,
            'revenue' => $revenue,
            'remitted' => (int) $groups->sum('remitted'),
            'outstanding' => (int) $groups->sum('outstanding'),
            'commission' => $commission,
            'owner_share' => $ownerShare,
            'expenses' => (int) $expenses,
            'owner_result' => $result,
            'margin' => $revenue > 0 ? round($result / $revenue * 100, 1) : null,
            'pending_declarations' => (clone $pending)->count(),
            'pending_declarations_amount' => (int) (clone $pending)->sum('amount'),
        ];
    }

    /** Agrégats par véhicule : [vehicle_id => [revenue, commission, owner_share, expenses, owner_result, outstanding]]. */
    public function perVehicle(string $from, string $to): Collection
    {
        $revenues = $this->revenueGroups($from, $to, [], ['vehicle_id', 'driver_id', 'commission_rate'])->groupBy('vehicle_id');
        $expenses = $this->expenseQuery($from, $to)->whereNotNull('vehicle_id')
            ->groupBy('vehicle_id')->select('vehicle_id', DB::raw('SUM(amount) as total'))->pluck('total', 'vehicle_id');

        return $revenues->keys()->merge($expenses->keys())->unique()->mapWithKeys(function ($vehicleId) use ($revenues, $expenses) {
            $groups = $revenues->get($vehicleId, collect());
            $revenue = (int) $groups->sum('revenue');
            $commission = $this->commissionOf($groups);
            $expense = (int) ($expenses[$vehicleId] ?? 0);

            return [$vehicleId => [
                'revenue' => $revenue,
                'remitted' => (int) $groups->sum('remitted'),
                'outstanding' => (int) $groups->sum('outstanding'),
                'commission' => $commission,
                'owner_share' => $revenue - $commission,
                'expenses' => $expense,
                'owner_result' => $revenue - $commission - $expense,
            ]];
        });
    }

    /** Agrégats par chauffeur : [driver_id => [revenue, commission, outstanding, days]]. */
    public function perDriver(string $from, string $to): Collection
    {
        $groups = $this->revenueGroups($from, $to, [], ['driver_id', 'commission_rate'])->groupBy('driver_id');
        $days = DailyRevenue::active()->validated()->between($from, $to)
            ->groupBy('driver_id')->select('driver_id', DB::raw('COUNT(DISTINCT date) as days'))->pluck('days', 'driver_id');

        return $groups->map(fn ($g, $driverId) => [
            'revenue' => (int) $g->sum('revenue'),
            'remitted' => (int) $g->sum('remitted'),
            'outstanding' => (int) $g->sum('outstanding'),
            'commission' => $this->commissionOf($g),
            'days' => (int) ($days[$driverId] ?? 0),
        ]);
    }

    /** Dépenses par grande catégorie : [group => total]. */
    public function expensesByGroup(string $from, string $to, array $filters = []): Collection
    {
        return $this->expenseQuery($from, $to, $filters)
            ->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->groupBy('expense_categories.group')
            ->select('expense_categories.group', DB::raw('SUM(expenses.amount) as total'))
            ->pluck('total', 'group')
            ->map(fn ($v) => (int) $v);
    }

    /** Recettes validées par jour : [Y-m-d => total]. */
    public function dailyRevenue(string $from, string $to, array $filters = []): Collection
    {
        return $this->revenueQuery($from, $to, $filters)
            ->groupBy('date')->orderBy('date')
            ->select('date', DB::raw('SUM(amount) as total'))
            ->toBase()->get()
            ->mapWithKeys(fn ($row) => [substr((string) $row->date, 0, 10) => (int) $row->total]);
    }

    /** Dépenses par jour : [Y-m-d => total]. */
    public function dailyExpenses(string $from, string $to, array $filters = []): Collection
    {
        return $this->expenseQuery($from, $to, $filters)
            ->groupBy('date')->orderBy('date')
            ->select('date', DB::raw('SUM(amount) as total'))
            ->toBase()->get()
            ->mapWithKeys(fn ($row) => [substr((string) $row->date, 0, 10) => (int) $row->total]);
    }

    private function revenueQuery(string $from, string $to, array $filters = []): Builder
    {
        return DailyRevenue::query()->active()->validated()->between($from, $to)
            ->when($filters['vehicle_id'] ?? null, fn ($q, $id) => $q->where('vehicle_id', $id))
            ->when($filters['driver_id'] ?? null, fn ($q, $id) => $q->where('driver_id', $id));
    }

    /** Sommes par groupe (lignes stdClass : revenue, remitted, outstanding + colonnes de groupe). */
    private function revenueGroups(string $from, string $to, array $filters, array $groupBy): Collection
    {
        return $this->revenueQuery($from, $to, $filters)
            ->groupBy($groupBy)
            ->select([
                ...$groupBy,
                DB::raw('SUM(amount) as revenue'),
                DB::raw('SUM(remitted_amount) as remitted'),
                DB::raw('SUM(CASE WHEN shortfall_transferred_at IS NULL THEN amount - remitted_amount ELSE 0 END) as outstanding'),
            ])
            ->toBase()
            ->get();
    }

    private function commissionOf(Collection $groups): int
    {
        return (int) $groups->sum(fn ($g) => Money::percent((int) $g->revenue, (string) $g->commission_rate));
    }

    private function expenseQuery(string $from, string $to, array $filters = []): Builder
    {
        return Expense::query()->active()->between($from, $to)
            ->when($filters['vehicle_id'] ?? null, fn ($q, $id) => $q->where('expenses.vehicle_id', $id))
            // Une dépense est rattachée à un véhicule, jamais à un chauffeur.
            ->when($filters['driver_id'] ?? null, fn ($q) => $q->whereRaw('1 = 0'));
    }
}
