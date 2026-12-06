<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Revenue\Models\DailyRevenue;
use Carbon\CarbonImmutable;

/** État financier détaillé d'un taxi sur une période. */
class VehicleFinancials
{
    public function __construct(private FinanceSummary $summary) {}

    public function for(Vehicle $vehicle, string $from, string $to): array
    {
        $totals = $this->summary->totals($from, $to, ['vehicle_id' => $vehicle->id]);
        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);

        $downtimeDays = $vehicle->downtimes()
            ->where('starts_on', '<=', $to)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $from))
            ->get()
            ->sum(fn ($d) => $d->daysWithin($start, $end));

        $workedDays = DailyRevenue::active()->validated()->where('vehicle_id', $vehicle->id)
            ->between($from, $to)->distinct()->count('date');

        return [
            ...$totals,
            'worked_days' => $workedDays,
            'downtime_days' => (int) $downtimeDays,
            // Objet JSON même vide (« {} » et non « [] »).
            'expenses_by_group' => (object) $this->summary->expensesByGroup($from, $to, ['vehicle_id' => $vehicle->id])->all(),
            'daily_revenue' => $this->summary->dailyRevenue($from, $to, ['vehicle_id' => $vehicle->id]),
        ];
    }
}
