<?php

namespace App\Modules\Revenue\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Revenue\Enums\RevenueStatus;
use App\Modules\Revenue\Models\DailyRevenue;
use Illuminate\Validation\ValidationException;

/** Validation d'une recette déclarée par le chauffeur (montant remis éventuellement corrigé). */
class ValidateRevenue
{
    public function __construct(private UpdateRevenue $update) {}

    public function __invoke(DailyRevenue $revenue, User $by, array $corrections = []): DailyRevenue
    {
        if ($revenue->status === RevenueStatus::Validated) {
            throw ValidationException::withMessages(['revenue' => 'Cette recette est déjà validée.']);
        }
        if ($corrections) {
            ($this->update)($revenue, $corrections);
        } else {
            $this->update->assertEditable($revenue);
        }

        $revenue->forceFill(['status' => RevenueStatus::Validated, 'validated_by' => $by->id, 'validated_at' => now()])->save();

        return $revenue;
    }
}
