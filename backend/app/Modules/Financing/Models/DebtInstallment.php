<?php

namespace App\Modules\Financing\Models;

use App\Modules\Core\Casts\DateOnly;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Échéance du plan de remboursement. Son état (payée, partielle) est calculé à partir des remboursements. */
class DebtInstallment extends Model
{
    protected $fillable = ['business_debt_id', 'number', 'due_on', 'amount'];

    protected function casts(): array
    {
        return ['due_on' => DateOnly::class, 'amount' => 'integer', 'number' => 'integer'];
    }

    public function debt(): BelongsTo
    {
        return $this->belongsTo(BusinessDebt::class, 'business_debt_id');
    }
}
