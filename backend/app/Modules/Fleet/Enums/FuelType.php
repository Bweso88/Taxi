<?php

namespace App\Modules\Fleet\Enums;

enum FuelType: string
{
    case Petrol = 'essence';
    case Diesel = 'gasoil';
    case Hybrid = 'hybride';
    case Electric = 'electrique';

    public function label(): string
    {
        return match ($this) {
            self::Petrol => 'Essence',
            self::Diesel => 'Gasoil',
            self::Hybrid => 'Hybride',
            self::Electric => 'Électrique',
        };
    }
}
