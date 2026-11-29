<?php

namespace App\Modules\Revenue\Enums;

enum RevenueStatus: string
{
    /** Déclarée par le chauffeur depuis l'application, en attente de contrôle. */
    case Declared = 'declared';
    /** Contrôlée par le gestionnaire ou le propriétaire : prise en compte dans la paie. */
    case Validated = 'validated';

    public function label(): string
    {
        return match ($this) {
            self::Declared => 'À valider',
            self::Validated => 'Validée',
        };
    }
}
