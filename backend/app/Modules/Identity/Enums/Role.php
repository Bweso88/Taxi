<?php

namespace App\Modules\Identity\Enums;

enum Role: string
{
    /** Propriétaire : accès complet, validations, paie, clôtures. */
    case Admin = 'admin';
    /** Gestionnaire : saisie des recettes, dépenses et opérations autorisées. */
    case Manager = 'manager';
    /** Chauffeur : consultation de ses propres données, déclaration de recette. */
    case Driver = 'driver';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Manager => 'Gestionnaire',
            self::Driver => 'Chauffeur',
        };
    }

    public function isStaff(): bool
    {
        return $this !== self::Driver;
    }
}
