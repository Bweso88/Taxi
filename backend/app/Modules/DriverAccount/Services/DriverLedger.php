<?php

namespace App\Modules\DriverAccount\Services;

use App\Modules\DriverAccount\Enums\TransactionType;
use App\Modules\DriverAccount\Models\DriverTransaction;
use App\Modules\Fleet\Models\Driver;
use Illuminate\Support\Collection;

/**
 * Compte financier d'un chauffeur (créances du propriétaire sur le chauffeur).
 *
 * Solde dû = Σ débits (avances, prêts, recettes non remises, retenues exceptionnelles)
 *          − Σ crédits (remboursements, retenues sur commission).
 *
 * Les crédits sont imputés aux débits dans l'ordre de leur échéance (premier exigible,
 * premier remboursé). Chaque débit affiche ainsi son montant remboursé et son reste, et un
 * remboursement n'est jamais compté deux fois.
 */
class DriverLedger
{
    /** @return Collection<int, DriverTransaction> */
    public function transactions(Driver $driver): Collection
    {
        return $driver->transactions()->effective()->orderBy('date')->orderBy('id')->get();
    }

    public function balance(Driver $driver): int
    {
        return (int) $this->transactions($driver)->sum(fn (DriverTransaction $t) => $t->signedAmount());
    }

    /**
     * Débits avec leur part remboursée et leur reste dû.
     *
     * @return Collection<int, array{transaction: DriverTransaction, repaid: int, remaining: int}>
     */
    public function allocation(Driver $driver): Collection
    {
        $transactions = $this->transactions($driver);
        $credit = (int) $transactions->reject(fn ($t) => $t->type->isDebit())->sum('amount');

        return $transactions
            ->filter(fn ($t) => $t->type->isDebit())
            ->sortBy(fn ($t) => [$t->effectiveDueDate(), $t->date->toDateString(), $t->id])
            ->values()
            ->map(function (DriverTransaction $debit) use (&$credit) {
                $repaid = min($credit, $debit->amount);
                $credit -= $repaid;

                return ['transaction' => $debit, 'repaid' => $repaid, 'remaining' => $debit->amount - $repaid];
            });
    }

    /** Reste dû sur les créances exigibles au plus tard à cette date (retenables sur la paie). */
    public function eligibleRemaining(Driver $driver, string $asOf): int
    {
        return (int) $this->allocation($driver)
            ->filter(fn ($item) => $item['transaction']->effectiveDueDate() <= $asOf)
            ->sum('remaining');
    }

    /** Synthèse par type d'opération. */
    public function summary(Driver $driver): array
    {
        $transactions = $this->transactions($driver);
        $sum = fn (TransactionType $type) => (int) $transactions->where('type', $type)->sum('amount');
        $allocation = $this->allocation($driver);

        return [
            'advances_total' => $sum(TransactionType::Advance),
            'loans_total' => $sum(TransactionType::Loan),
            'shortfalls_total' => $sum(TransactionType::Shortfall),
            'exceptional_deductions_total' => $sum(TransactionType::ExceptionalDeduction),
            'repayments_total' => $sum(TransactionType::Repayment),
            'payroll_deductions_total' => $sum(TransactionType::PayrollDeduction),
            'loans_outstanding' => (int) $allocation->filter(fn ($i) => $i['transaction']->type === TransactionType::Loan)->sum('remaining'),
            'advances_outstanding' => (int) $allocation->filter(fn ($i) => $i['transaction']->type === TransactionType::Advance)->sum('remaining'),
            'balance' => (int) $transactions->sum(fn ($t) => $t->signedAmount()),
        ];
    }
}
