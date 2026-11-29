<?php

namespace App\Modules\Revenue\Actions;

use App\Modules\Revenue\Models\DailyRevenue;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Enregistre un complément remis par le chauffeur sur une recette partiellement remise. */
class RemitRevenue
{
    public function __construct(private UpdateRevenue $update) {}

    public function __invoke(DailyRevenue $revenue, int $amount): DailyRevenue
    {
        $this->update->assertEditable($revenue);

        return DB::transaction(function () use ($revenue, $amount) {
            $revenue = DailyRevenue::whereKey($revenue->id)->lockForUpdate()->firstOrFail();
            if ($amount > $revenue->outstanding()) {
                throw ValidationException::withMessages(['amount' => 'Le montant dépasse le reste à remettre ('.number_format($revenue->outstanding(), 0, ',', ' ').' FCFA).']);
            }
            $revenue->update(['remitted_amount' => $revenue->remitted_amount + $amount]);

            return $revenue;
        });
    }
}
