<?php

namespace App\Modules\DriverAccount\Actions;

use App\Modules\Core\Support\PeriodLock;
use App\Modules\DriverAccount\Models\DriverTransaction;
use App\Modules\DriverAccount\Services\DriverLedger;
use App\Modules\Identity\Models\User;
use Illuminate\Validation\ValidationException;

class CancelTransaction
{
    public function __construct(private DriverLedger $ledger) {}

    public function __invoke(DriverTransaction $transaction, string $reason, User $by): void
    {
        if ($transaction->isCancelled()) {
            throw ValidationException::withMessages(['transaction' => 'Cette opération est déjà annulée.']);
        }
        if ($transaction->type->isSystem()) {
            throw ValidationException::withMessages(['transaction' => 'Une opération générée par la paie ne peut pas être annulée.']);
        }
        PeriodLock::assertOpen($transaction->date);

        // Annuler une avance déjà (en partie) remboursée rendrait le solde négatif.
        if ($transaction->type->isDebit() && $this->ledger->balance($transaction->driver) - $transaction->amount < 0) {
            throw ValidationException::withMessages(['transaction' => 'Cette créance a déjà été remboursée en partie : annulez d\'abord le remboursement.']);
        }

        $transaction->cancel($by, $reason);
    }
}
