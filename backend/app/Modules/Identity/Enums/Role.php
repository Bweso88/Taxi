<?php

namespace App\Modules\Identity\Enums;

enum Role: string
{
    /** Propriétaire : accès complet, validations, paie, clôtures. */
    case Admin = 'admin';
    /** Gestionnaire : saisie des recettes, dépenses et opérations autorisées. */
    case Manager = 'manager';
    /** Lecteur : consultation de toutes les données (statistiques, finances, réparations), aucune saisie. */
    case Viewer = 'viewer';
    /** Chauffeur : consultation de ses propres données, déclaration de recette. */
    case Driver = 'driver';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Manager => 'Gestionnaire',
            self::Viewer => 'Lecteur',
            self::Driver => 'Chauffeur',
        };
    }

    /** Accès en lecture à toute l'activité : propriétaire, gestionnaire, lecteur. */
    public function isStaff(): bool
    {
        return $this !== self::Driver;
    }

    /** Peut saisir et modifier des opérations : propriétaire et gestionnaire (pas le lecteur). */
    public function canOperate(): bool
    {
        return $this === self::Admin || $this === self::Manager;
    }
}
