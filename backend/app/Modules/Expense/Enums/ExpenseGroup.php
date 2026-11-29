<?php

namespace App\Modules\Expense\Enums;

enum ExpenseGroup: string
{
    case Fuel = 'fuel';
    case Maintenance = 'maintenance';
    case Repair = 'repair';
    case Daily = 'daily';
    case Administrative = 'administrative';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::Fuel => 'Carburant',
            self::Maintenance => 'Entretien',
            self::Repair => 'Réparations',
            self::Daily => 'Charges quotidiennes',
            self::Administrative => 'Charges administratives',
            self::General => 'Frais généraux',
        };
    }

    /** Catégories créées à l'installation (modifiables ensuite). */
    public function defaultCategories(): array
    {
        return match ($this) {
            self::Fuel => ['Essence', 'Gasoil'],
            self::Maintenance => ['Vidange', 'Filtres', 'Pneumatiques', 'Batterie', 'Freins', 'Amortisseurs'],
            self::Repair => ['Moteur', 'Boîte de vitesses', 'Électricité', 'Carrosserie', 'Pneumatiques'],
            self::Daily => ['Lavage', 'Stationnement', 'Péage', 'Petites dépenses'],
            self::Administrative => ['Assurance', 'Visite technique', 'Carte grise', 'Taxes', 'Documents administratifs'],
            self::General => ['Loyer / bureau', 'Communication', 'Autres frais'],
        };
    }
}
