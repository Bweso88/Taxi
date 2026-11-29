<?php

namespace App\Modules\DriverAccount\Actions;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Support\PeriodLock;
use App\Modules\DriverAccount\Enums\TransactionStatus;
use App\Modules\DriverAccount\Models\DriverTransaction;
use App\Modules\Identity\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Décision du propriétaire sur une opération en attente. À l'approbation, l'opération est
 * datée du jour où l'argent est effectivement remis (sauf date explicite).
 */
class ReviewTransaction
{
    public function approve(DriverTransaction $transaction, User $by, ?string $date = null, ?int $amount = null): DriverTransaction
    {
        $this->assertPending($transaction);
        $date ??= now()->toDateString();
        PeriodLock::assertOpen($date);

        $transaction->forceFill([
            'status' => TransactionStatus::Approved,
            'date' => $date,
            'amount' => $amount ?? $transaction->amount,
            'authorized_by' => $by->id,
            'authorized_at' => now(),
        ])->save();
        AuditLog::record($transaction, 'approved');

        return $transaction;
    }

    public function reject(DriverTransaction $transaction, User $by, string $reason): DriverTransaction
    {
        $this->assertPending($transaction);
        $transaction->forceFill(['status' => TransactionStatus::Rejected, 'authorized_by' => $by->id, 'authorized_at' => now()])->save();
        AuditLog::record($transaction, 'rejected', reason: $reason);

        return $transaction;
    }

    private function assertPending(DriverTransaction $transaction): void
    {
        if ($transaction->isCancelled() || $transaction->status !== TransactionStatus::Requested) {
            throw ValidationException::withMessages(['transaction' => 'Cette opération n\'est pas en attente de validation.']);
        }
    }
}
