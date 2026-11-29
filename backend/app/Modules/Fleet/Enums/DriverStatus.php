<?php

namespace App\Modules\Fleet\Enums;

enum DriverStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Actif',
            self::Suspended => 'Suspendu',
            self::Inactive => 'Parti',
        };
    }
}
