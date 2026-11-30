<?php

namespace App\Modules\Maintenance\Services;

use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Maintenance\Enums\MaintenanceType;
use App\Modules\Maintenance\Models\MaintenanceRecord;
use Carbon\CarbonImmutable;

/**
 * Vidange mensuelle à jour fixe (ex. le 15 de chaque mois).
 *
 * Une échéance est « faite » si une vidange est enregistrée entre 7 jours avant l'échéance et
 * 8 jours avant l'échéance suivante. Prochaine échéance : la plus ancienne échéance non faite
 * depuis la mise en place du calendrier ; elle est en retard si sa date est passée.
 */
class OilChangeSchedule
{
    public const REMINDER_DAYS = 7;

    /** @return array{day: int, due_on: string, days_left: int, status: string, last_on: ?string, last_mileage: ?int}|null */
    public function for(Vehicle $vehicle, ?CarbonImmutable $today = null): ?array
    {
        if (! $vehicle->oil_change_day) {
            return null;
        }
        $today ??= CarbonImmutable::today();
        $since = CarbonImmutable::parse($vehicle->oil_schedule_since ?? $vehicle->created_at)->startOfDay();
        $dates = MaintenanceRecord::where('vehicle_id', $vehicle->id)->where('type', MaintenanceType::OilChange)
            ->orderByDesc('performed_on')->get(['performed_on', 'mileage']);

        // Première échéance prise en compte : celle du mois de mise en place (ou la suivante).
        $due = $this->occurrence($since, $vehicle->oil_change_day);
        if ($due->lt($since)) {
            $due = $this->occurrence($since->addMonthNoOverflow(), $vehicle->oil_change_day);
        }
        // On avance tant que l'échéance est faite (maximum 3 ans pour borner la boucle).
        for ($i = 0; $i < 36; $i++) {
            $next = $this->occurrence($due->addMonthNoOverflow(), $vehicle->oil_change_day);
            $done = $dates->contains(fn ($r) => $r->performed_on->betweenIncluded($due->subDays(7), $next->subDays(8)));
            if (! $done) {
                break;
            }
            $due = $next;
        }

        $daysLeft = (int) $today->diffInDays($due, false);
        $last = $dates->first();

        return [
            'day' => $vehicle->oil_change_day,
            'due_on' => $due->toDateString(),
            'days_left' => $daysLeft,
            'status' => $daysLeft < 0 ? 'overdue' : ($daysLeft <= self::REMINDER_DAYS ? 'due_soon' : 'ok'),
            'last_on' => $last?->performed_on->toDateString(),
            'last_mileage' => $last?->mileage,
        ];
    }

    private function occurrence(CarbonImmutable $month, int $day): CarbonImmutable
    {
        return $month->startOfMonth()->setDay(min($day, $month->daysInMonth));
    }
}
