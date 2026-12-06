<?php

namespace App\Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Paramètres modifiables par le propriétaire (taux de commission par défaut, coordonnées…).
 */
class Setting extends Model
{
    public const DEFAULT_COMMISSION_RATE = 'default_commission_rate';

    public const COMPANY_NAME = 'company_name';

    public const MANAGER_PHONE = 'manager_phone';

    /** Suivi de position des chauffeurs en service : « 0 » (désactivé, par défaut) ou « 1 ». */
    public const TRACKING_ENABLED = 'tracking_enabled';

    /** Intervalle d'envoi de la position, en minutes. */
    public const TRACKING_INTERVAL = 'tracking_interval_minutes';

    /** Valeurs utilisées tant qu'aucun paramètre n'est enregistré. */
    public const DEFAULTS = [
        self::DEFAULT_COMMISSION_RATE => '25',
        self::COMPANY_NAME => 'TAXI MANAGER',
        self::MANAGER_PHONE => null,
        self::TRACKING_ENABLED => '0',
        self::TRACKING_INTERVAL => '5',
    ];

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public static function get(string $key): ?string
    {
        return Cache::rememberForever("setting.{$key}", fn () => self::find($key)?->value ?? self::DEFAULTS[$key] ?? null);
    }

    public static function put(string $key, ?string $value): void
    {
        self::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget("setting.{$key}");
    }

    public static function defaultCommissionRate(): float
    {
        return (float) self::get(self::DEFAULT_COMMISSION_RATE);
    }

    /** @return array<string, string|null> */
    public static function allValues(): array
    {
        return collect(self::DEFAULTS)->map(fn ($default, $key) => self::get($key))->all();
    }
}
