<?php

namespace App\Modules\Fleet\Enums;

enum VehicleStatus: string
{
    case Active = 'active';
    case Broken = 'broken';
    case Maintenance = 'maintenance';
    case Immobilized = 'immobilized';
    case Sold = 'sold';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'En activité',
            self::Broken => 'En panne',
            self::Maintenance => 'En maintenance',
            self::Immobilized => 'Immobilisé',
            self::Sold => 'Vendu',
        };
    }

    /** Statuts qui ouvrent une période d'immobilisation (jours non travaillés). */
    public function isDowntime(): bool
    {
        return in_array($this, [self::Broken, self::Maintenance, self::Immobilized], true);
    }
}
