<?php

namespace App\Modules\Revenue\Actions;

use App\Modules\Core\Support\PeriodLock;
use App\Modules\Revenue\Models\DailyRevenue;
use Illuminate\Validation\ValidationException;

/** Correction d'une recette (période ouverte). Chaque modification est journalisée. */
class UpdateRevenue
{
    public function __invoke(DailyRevenue $revenue, array $data): DailyRevenue
    {
        $this->assertEditable($revenue);

        $amount = (int) ($data['amount'] ?? $revenue->amount);
        $remitted = (int) ($data['remitted_amount'] ?? $revenue->remitted_amount);
        if ($remitted > $amount) {
            throw ValidationException::withMessages(['remitted_amount' => 'Le montant remis ne peut pas dépasser la recette.']);
        }

        if (isset($data['envelopes'])) {
            RecordRevenue::coverage(['date' => $revenue->date->toDateString(), 'period_start' => $revenue->startDate()->toDateString(), 'envelopes' => $data['envelopes']]);
        }
        $revenue->update(array_intersect_key($data, array_flip(['amount', 'remitted_amount', 'envelopes', 'start_mileage', 'end_mileage', 'comment'])));

        return $revenue;
    }

    public function assertEditable(DailyRevenue $revenue): void
    {
        if ($revenue->isCancelled()) {
            throw ValidationException::withMessages(['revenue' => 'Cette recette est annulée.']);
        }
        if ($revenue->shortfall_transferred_at) {
            throw ValidationException::withMessages(['revenue' => 'Le reste de cette recette a déjà été transféré en dette du chauffeur.']);
        }
        PeriodLock::assertOpen($revenue->date, $revenue->driver_id);
    }
}
