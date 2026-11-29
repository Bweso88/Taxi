<?php

namespace App\Modules\Fleet\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case MtnMomo = 'mtn_momo';
    case AirtelMoney = 'airtel_money';
    case BankTransfer = 'bank_transfer';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Espèces',
            self::MtnMomo => 'MTN Mobile Money',
            self::AirtelMoney => 'Airtel Money',
            self::BankTransfer => 'Virement bancaire',
        };
    }
}
