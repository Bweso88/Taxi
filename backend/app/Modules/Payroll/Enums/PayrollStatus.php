<?php

namespace App\Modules\Payroll\Enums;

enum PayrollStatus: string
{
    case Validated = 'validated';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Validated => 'Validée, à payer',
            self::PartiallyPaid => 'Payée partiellement',
            self::Paid => 'Soldée',
        };
    }
}
