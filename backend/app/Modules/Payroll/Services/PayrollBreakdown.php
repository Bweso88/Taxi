<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Core\Support\Period;

/**
 * Détail du calcul de la rémunération d'un chauffeur pour un mois.
 *
 *   Commission brute   = Σ (recettes validées × taux du chauffeur au jour de la recette)
 *   Retenues           = min(commission, recettes non remises du mois + dettes exigibles)
 *   Net à payer        = commission − retenues          (jamais négatif)
 *   Dette reportée     = dettes totales + non remis − retenues
 */
final readonly class PayrollBreakdown
{
    /** @param list<array{rate: float, revenue: int, commission: int}> $rates */
    public function __construct(
        public Period $period,
        public int $driverId,
        public int $grossRevenue,
        public int $remitted,
        public int $workedDays,
        public array $rates,
        public int $commission,
        public int $unremitted,
        public int $eligibleDebt,
        public int $totalDebt,
        public int $deductions,
        public int $net,
        public int $carriedDebt,
        public int $pendingDeclarations,
    ) {}

    public function toArray(): array
    {
        return [
            'period' => $this->period->key(),
            'period_label' => $this->period->label(),
            'driver_id' => $this->driverId,
            'gross_revenue' => $this->grossRevenue,
            'remitted' => $this->remitted,
            'worked_days' => $this->workedDays,
            'rates' => $this->rates,
            'commission' => $this->commission,
            'unremitted' => $this->unremitted,
            'eligible_debt' => $this->eligibleDebt,
            'total_debt' => $this->totalDebt,
            'deductions' => $this->deductions,
            'net' => $this->net,
            'carried_debt' => $this->carriedDebt,
            'pending_declarations' => $this->pendingDeclarations,
        ];
    }
}
