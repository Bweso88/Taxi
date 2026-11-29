<?php

namespace App\Modules\Maintenance\Enums;

use App\Modules\Expense\Enums\ExpenseGroup;

enum MaintenanceType: string
{
    case OilChange = 'oil_change';
    case Repair = 'repair';
    case PartReplacement = 'part_replacement';
    case Tires = 'tires';
    case Battery = 'battery';
    case TechnicalInspection = 'technical_inspection';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::OilChange => 'Vidange',
            self::Repair => 'Réparation',
            self::PartReplacement => 'Changement de pièce',
            self::Tires => 'Pneumatiques',
            self::Battery => 'Batterie',
            self::TechnicalInspection => 'Visite technique',
            self::Other => 'Autre intervention',
        };
    }

    /** Catégorie de dépense utilisée pour enregistrer le coût de l'intervention. */
    public function expenseCategory(): array
    {
        return match ($this) {
            self::OilChange => [ExpenseGroup::Maintenance, 'Vidange'],
            self::Tires => [ExpenseGroup::Maintenance, 'Pneumatiques'],
            self::Battery => [ExpenseGroup::Maintenance, 'Batterie'],
            self::PartReplacement => [ExpenseGroup::Maintenance, 'Filtres'],
            self::TechnicalInspection => [ExpenseGroup::Administrative, 'Visite technique'],
            self::Repair, self::Other => [ExpenseGroup::Repair, 'Moteur'],
        };
    }
}
