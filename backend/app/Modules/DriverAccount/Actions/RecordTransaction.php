<?php

namespace App\Modules\DriverAccount\Actions;

use App\Modules\Core\Support\PeriodLock;
use App\Modules\DriverAccount\Enums\TransactionStatus;
use App\Modules\DriverAccount\Enums\TransactionType;
use App\Modules\DriverAccount\Models\DriverTransaction;
use App\Modules\DriverAccount\Services\DriverLedger;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre une avance, un prêt, une retenue exceptionnelle ou un remboursement.
 *
 * - Propriétaire : opération validée immédiatement.
 * - Gestionnaire : les sorties d'argent (avance, prêt) et les retenues restent « en attente »
 *   jusqu'à validation du propriétaire ; un remboursement reçu est enregistré directement.
 * - Chauffeur : demande d'avance ou de prêt, toujours « en attente ».
 */
class RecordTransaction
{
    public function __construct(private DriverLedger $ledger) {}

    public function __invoke(Driver $driver, array $data, User $by): DriverTransaction
    {
        $type = TransactionType::from($data['type']);
        if ($type->isSystem()) {
            throw ValidationException::withMessages(['type' => 'Ce type d\'opération est créé automatiquement par la paie.']);
        }
        if ($by->isDriver() && ! in_array($type, [TransactionType::Advance, TransactionType::Loan], true)) {
            throw ValidationException::withMessages(['type' => 'Vous pouvez seulement demander une avance ou un prêt.']);
        }
        PeriodLock::assertOpen($data['date']);

        return DB::transaction(function () use ($driver, $data, $by, $type) {
            Driver::whereKey($driver->id)->lockForUpdate()->first();

            if ($type === TransactionType::Repayment) {
                $balance = $this->ledger->balance($driver);
                if ($data['amount'] > $balance) {
                    throw ValidationException::withMessages([
                        'amount' => 'Le remboursement dépasse la dette du chauffeur ('.number_format(max(0, $balance), 0, ',', ' ').' FCFA).',
                    ]);
                }
            }

            $autoApproved = $by->isAdmin() || ($by->isManager() && $type === TransactionType::Repayment);

            $transaction = new DriverTransaction([
                'driver_id' => $driver->id,
                'date' => $data['date'],
                'type' => $type,
                'amount' => (int) $data['amount'],
                'reason' => $data['reason'] ?? null,
                'due_on' => $type->isDebit() ? ($data['due_on'] ?? null) : null,
                'status' => $autoApproved ? TransactionStatus::Approved : TransactionStatus::Requested,
                'recorded_by' => $by->id,
            ]);
            if ($autoApproved) {
                $transaction->forceFill(['authorized_by' => $by->id, 'authorized_at' => now()]);
            }
            $transaction->save();

            return $transaction;
        });
    }
}
