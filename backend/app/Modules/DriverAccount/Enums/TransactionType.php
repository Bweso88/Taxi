<?php

namespace App\Modules\DriverAccount\Enums;

/**
 * Opérations du compte d'un chauffeur. Les débits augmentent ce que le chauffeur doit au
 * propriétaire (créance) ; les crédits la diminuent.
 */
enum TransactionType: string
{
    case Advance = 'advance';
    case Loan = 'loan';
    /** Recette non remise transférée en dette lors de la validation de la paie (automatique). */
    case Shortfall = 'shortfall';
    /** Retenue exceptionnelle explicitement autorisée (dommage, amende…). */
    case ExceptionalDeduction = 'exceptional_deduction';
    case Repayment = 'repayment';
    /** Retenue opérée sur la commission lors de la paie (automatique). */
    case PayrollDeduction = 'payroll_deduction';

    public function label(): string
    {
        return match ($this) {
            self::Advance => 'Avance sur commission',
            self::Loan => 'Prêt au chauffeur',
            self::Shortfall => 'Recette non remise',
            self::ExceptionalDeduction => 'Retenue exceptionnelle',
            self::Repayment => 'Remboursement',
            self::PayrollDeduction => 'Retenue sur commission',
        };
    }

    public function isDebit(): bool
    {
        return in_array($this, [self::Advance, self::Loan, self::Shortfall, self::ExceptionalDeduction], true);
    }

    /** Types créés uniquement par le système (paie), jamais saisis à la main. */
    public function isSystem(): bool
    {
        return in_array($this, [self::Shortfall, self::PayrollDeduction], true);
    }

    /** Types qu'un gestionnaire peut enregistrer (soumis à validation pour les sorties d'argent). */
    public static function manual(): array
    {
        return [self::Advance, self::Loan, self::ExceptionalDeduction, self::Repayment];
    }
}
