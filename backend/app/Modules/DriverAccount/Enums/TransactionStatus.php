<?php

namespace App\Modules\DriverAccount\Enums;

enum TransactionStatus: string
{
    /** Demande du chauffeur ou saisie du gestionnaire, en attente du propriétaire. */
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'En attente',
            self::Approved => 'Validée',
            self::Rejected => 'Refusée',
        };
    }
}
