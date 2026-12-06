<?php

namespace App\Modules\Tracking\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Tracking\Models\DriverShift;
use App\Modules\Tracking\Models\LocationPoint;

/** Réglages et règles du suivi de position. */
class Tracking
{
    public const RETENTION_DAYS = 90;

    public static function enabled(): bool
    {
        return Setting::get(Setting::TRACKING_ENABLED) === '1';
    }

    public static function intervalMinutes(): int
    {
        return max(1, (int) Setting::get(Setting::TRACKING_INTERVAL));
    }

    /** Désactivation : les services en cours sont terminés (plus aucune position acceptée). */
    public static function closeOpenShifts(): int
    {
        return DriverShift::whereNull('ended_at')->update(['ended_at' => now()]);
    }

    /** Positions plus anciennes que la durée de conservation. */
    public static function purge(): int
    {
        return LocationPoint::where('recorded_at', '<', now()->subDays(self::RETENTION_DAYS))->delete();
    }
}
