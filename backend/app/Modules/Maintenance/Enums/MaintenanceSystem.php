<?php

namespace App\Modules\Maintenance\Enums;

use App\Modules\Expense\Enums\ExpenseGroup;

/** Système du véhicule concerné par une intervention (analyse mécanique / électrique…). */
enum MaintenanceSystem: string
{
    case Mechanical = 'mechanical';
    case Electrical = 'electrical';
    case Bodywork = 'bodywork';
    case Tires = 'tires';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Mechanical => 'Mécanique',
            self::Electrical => 'Électrique',
            self::Bodywork => 'Carrosserie',
            self::Tires => 'Pneumatiques',
            self::Other => 'Autre',
        };
    }

    /** Catégorie de dépense d'une réparation de ce système. */
    public function repairCategory(): array
    {
        return match ($this) {
            self::Electrical => [ExpenseGroup::Repair, 'Électricité'],
            self::Bodywork => [ExpenseGroup::Repair, 'Carrosserie'],
            self::Tires => [ExpenseGroup::Repair, 'Pneumatiques'],
            self::Mechanical, self::Other => [ExpenseGroup::Repair, 'Moteur'],
        };
    }
}
