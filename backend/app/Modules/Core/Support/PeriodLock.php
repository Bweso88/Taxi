<?php

namespace App\Modules\Core\Support;

use App\Modules\Payroll\Models\DriverPayroll;
use App\Modules\Payroll\Models\MonthlyClosure;
use Illuminate\Validation\ValidationException;

/**
 * Verrouillage des périodes : aucune opération financière ne peut être créée, modifiée ou
 * annulée dans un mois clôturé. Les recettes d'un chauffeur sont également verrouillées
 * dès que sa rémunération du mois a été validée (pour ne pas fausser une paie déjà arrêtée).
 */
final class PeriodLock
{
    public static function isClosed(Period $period): bool
    {
        return MonthlyClosure::where('period', $period->startDate())->exists();
    }

    public static function assertOpen(\DateTimeInterface|string $date, ?int $driverId = null, string $field = 'date'): void
    {
        $period = Period::containing($date);

        if (self::isClosed($period)) {
            throw ValidationException::withMessages([
                $field => "La période de {$period->label()} est clôturée : opération impossible.",
            ]);
        }

        if ($driverId !== null && DriverPayroll::where('driver_id', $driverId)->where('period', $period->startDate())->exists()) {
            throw ValidationException::withMessages([
                $field => "La rémunération de {$period->label()} de ce chauffeur est déjà validée : ses recettes de ce mois sont verrouillées.",
            ]);
        }
    }
}
