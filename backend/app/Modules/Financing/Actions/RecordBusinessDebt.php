<?php

namespace App\Modules\Financing\Actions;

use App\Modules\Financing\Models\BusinessDebt;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre une dette et son plan de remboursement : soit des échéances mensuelles égales
 * (nombre + première date), soit un échéancier détaillé. Le total des échéances doit être égal
 * au total à rembourser.
 */
class RecordBusinessDebt
{
    public function __invoke(array $data, User $by): BusinessDebt
    {
        $total = (int) ($data['total_to_repay'] ?? $data['principal']);
        if ($total < (int) $data['principal']) {
            throw ValidationException::withMessages(['total_to_repay' => 'Le total à rembourser ne peut pas être inférieur au montant emprunté.']);
        }

        $schedule = ! empty($data['installments'])
            ? collect($data['installments'])->map(fn ($i) => ['due_on' => $i['due_on'], 'amount' => (int) $i['amount']])->sortBy('due_on')->values()
            : $this->monthly($total, (int) $data['installments_count'], $data['first_due_on']);

        if ($schedule->sum('amount') !== $total) {
            throw ValidationException::withMessages(['installments' => 'Le total des échéances ('.number_format($schedule->sum('amount'), 0, ',', ' ').' FCFA) doit être égal au total à rembourser.']);
        }

        return DB::transaction(function () use ($data, $by, $total, $schedule) {
            $debt = BusinessDebt::create([
                'creditor' => $data['creditor'],
                'creditor_phone' => $data['creditor_phone'] ?? null,
                'purpose' => $data['purpose'],
                'vehicle_id' => $data['vehicle_id'] ?? null,
                'principal' => (int) $data['principal'],
                'total_to_repay' => $total,
                'started_on' => $data['started_on'],
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $by->id,
            ]);
            foreach ($schedule->values() as $n => $i) {
                $debt->installments()->create(['number' => $n + 1, 'due_on' => $i['due_on'], 'amount' => $i['amount']]);
            }

            return $debt;
        });
    }

    /** Échéances mensuelles égales ; l'arrondi est reporté sur la dernière. */
    private function monthly(int $total, int $count, string $firstDueOn)
    {
        $base = intdiv($total, $count);
        $first = CarbonImmutable::parse($firstDueOn);

        return collect(range(0, $count - 1))->map(fn ($k) => [
            'due_on' => $first->addMonthsNoOverflow($k)->toDateString(),
            'amount' => $k === $count - 1 ? $total - $base * ($count - 1) : $base,
        ]);
    }
}
