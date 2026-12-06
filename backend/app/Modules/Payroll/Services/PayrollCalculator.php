<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Core\Support\Money;
use App\Modules\Core\Support\Period;
use App\Modules\DriverAccount\Services\DriverLedger;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Revenue\Enums\RevenueStatus;
use App\Modules\Revenue\Models\DailyRevenue;

/**
 * Calcul (sans effet de bord) de la rémunération mensuelle d'un chauffeur.
 * Seules les recettes validées et non annulées comptent. Les dépenses d'exploitation du
 * taxi ne sont JAMAIS déduites de la commission.
 */
class PayrollCalculator
{
    public function __construct(private DriverLedger $ledger) {}

    public function compute(Driver $driver, Period $period): PayrollBreakdown
    {
        $revenues = DailyRevenue::query()
            ->active()
            ->where('driver_id', $driver->id)
            ->between($period->startDate(), $period->endDate())
            ->get();

        $validated = $revenues->where('status', RevenueStatus::Validated);

        // Commission par taux : un changement de taux en cours de mois est respecté.
        $rates = $validated
            ->groupBy(fn (DailyRevenue $r) => (string) $r->commission_rate)
            ->map(fn ($group, $rate) => [
                'rate' => (float) $rate,
                'revenue' => (int) $group->sum('amount'),
                'commission' => Money::percent((int) $group->sum('amount'), $rate),
            ])
            ->values()
            ->all();

        $commission = (int) array_sum(array_column($rates, 'commission'));

        // Restes non remis du mois pas encore transférés en dette.
        $unremitted = (int) $validated->whereNull('shortfall_transferred_at')->sum(fn (DailyRevenue $r) => $r->outstanding());

        $eligibleDebt = $this->ledger->eligibleRemaining($driver, $period->endDate());
        $totalDebt = max(0, $this->ledger->balance($driver));

        $deductions = min($commission, $unremitted + $eligibleDebt);

        return new PayrollBreakdown(
            period: $period,
            driverId: $driver->id,
            grossRevenue: (int) $validated->sum('amount'),
            remitted: (int) $validated->sum('remitted_amount'),
            // Une enveloppe par jour travaillé.
            workedDays: (int) $validated->sum('envelopes'),
            rates: $rates,
            commission: $commission,
            unremitted: $unremitted,
            eligibleDebt: $eligibleDebt,
            totalDebt: $totalDebt,
            deductions: $deductions,
            net: $commission - $deductions,
            carriedDebt: $totalDebt + $unremitted - $deductions,
            pendingDeclarations: $revenues->where('status', RevenueStatus::Declared)->count(),
        );
    }
}
