<?php

namespace App\Modules\Financing\Services;

use App\Modules\Financing\Models\BusinessDebt;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * État d'une dette : les remboursements sont imputés aux échéances dans l'ordre (la plus ancienne
 * d'abord). Chaque échéance est payée, partielle, à venir ou en retard ; aucun remboursement n'est
 * compté deux fois.
 */
class DebtSchedule
{
    public const REMINDER_DAYS = 7;

    public function paid(BusinessDebt $debt): int
    {
        return (int) $debt->payments()->active()->sum('amount');
    }

    public function remaining(BusinessDebt $debt): int
    {
        return max(0, $debt->total_to_repay - $this->paid($debt));
    }

    /** @return Collection<int, array> */
    public function installments(BusinessDebt $debt, ?CarbonImmutable $today = null): Collection
    {
        $today ??= CarbonImmutable::today();
        $credit = $this->paid($debt);

        return $debt->installments()->get()->map(function ($i) use (&$credit, $today) {
            $paid = min($credit, $i->amount);
            $credit -= $paid;
            $remaining = $i->amount - $paid;
            $daysLeft = (int) $today->diffInDays($i->due_on, false);

            return [
                'id' => $i->id,
                'number' => $i->number,
                'due_on' => $i->due_on->toDateString(),
                'amount' => $i->amount,
                'paid' => $paid,
                'remaining' => $remaining,
                'days_left' => $daysLeft,
                'status' => match (true) {
                    $remaining === 0 => 'paid',
                    $daysLeft < 0 => 'overdue',
                    $daysLeft <= self::REMINDER_DAYS => 'due_soon',
                    $paid > 0 => 'partial',
                    default => 'upcoming',
                },
            ];
        });
    }

    /** Synthèse d'une dette pour les listes. */
    public function summary(BusinessDebt $debt): array
    {
        $installments = $this->installments($debt);
        $paid = $this->paid($debt);
        $next = $installments->first(fn ($i) => $i['remaining'] > 0);

        return [
            'id' => $debt->id,
            'creditor' => $debt->creditor,
            'creditor_phone' => $debt->creditor_phone,
            'purpose' => $debt->purpose,
            'vehicle' => $debt->vehicle_id ? ['id' => $debt->vehicle_id, 'plate_number' => $debt->vehicle?->plate_number] : null,
            'principal' => $debt->principal,
            'total_to_repay' => $debt->total_to_repay,
            'interest' => $debt->interest(),
            'paid' => $paid,
            'remaining' => max(0, $debt->total_to_repay - $paid),
            'started_on' => $debt->started_on->toDateString(),
            'installments_count' => $installments->count(),
            'installments_paid' => $installments->where('status', 'paid')->count(),
            'overdue_amount' => (int) $installments->where('status', 'overdue')->sum('remaining'),
            'next_installment' => $next,
            'status' => $debt->isCancelled() ? 'cancelled' : ($paid >= $debt->total_to_repay ? 'repaid' : ($installments->contains('status', 'overdue') ? 'late' : 'active')),
            'notes' => $debt->notes,
        ];
    }

    /** Total restant dû par l'entreprise (dettes non annulées). */
    public function totalRemaining(): int
    {
        return (int) BusinessDebt::active()->get()->sum(fn ($d) => $this->remaining($d));
    }

    /** Montant des échéances du mois restant à payer. */
    public function dueBetween(string $from, string $to): int
    {
        return (int) BusinessDebt::active()->get()->sum(fn ($d) => $this->installments($d)
            ->filter(fn ($i) => $i['due_on'] >= $from && $i['due_on'] <= $to)->sum('remaining'));
    }
}
