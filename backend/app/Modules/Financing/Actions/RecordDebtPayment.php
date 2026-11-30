<?php

namespace App\Modules\Financing\Actions;

use App\Modules\Core\Support\PeriodLock;
use App\Modules\Financing\Models\BusinessDebt;
use App\Modules\Financing\Models\DebtPayment;
use App\Modules\Financing\Services\DebtSchedule;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Remboursement versé à un créancier ; il ne peut pas dépasser le reste dû. */
class RecordDebtPayment
{
    public function __construct(private DebtSchedule $schedule) {}

    public function __invoke(BusinessDebt $debt, array $data, User $by): DebtPayment
    {
        if ($debt->isCancelled()) {
            throw ValidationException::withMessages(['amount' => 'Cette dette est annulée.']);
        }
        PeriodLock::assertOpen($data['paid_on'], field: 'paid_on');

        return DB::transaction(function () use ($debt, $data, $by) {
            BusinessDebt::whereKey($debt->id)->lockForUpdate()->first();
            $remaining = $this->schedule->remaining($debt);
            if ((int) $data['amount'] > $remaining) {
                throw ValidationException::withMessages(['amount' => 'Le montant dépasse le reste dû ('.number_format($remaining, 0, ',', ' ').' FCFA).']);
            }

            return $debt->payments()->create([...$data, 'recorded_by' => $by->id]);
        });
    }
}
