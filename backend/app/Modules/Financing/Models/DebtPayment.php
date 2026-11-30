<?php

namespace App\Modules\Financing\Models;

use App\Modules\Core\Casts\DateOnly;
use App\Modules\Core\Concerns\Auditable;
use App\Modules\Core\Concerns\Cancellable;
use App\Modules\Fleet\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property int $amount */
class DebtPayment extends Model
{
    use Auditable, Cancellable;

    protected $fillable = ['business_debt_id', 'paid_on', 'amount', 'method', 'reference', 'recorded_by'];

    protected function casts(): array
    {
        return ['paid_on' => DateOnly::class, 'amount' => 'integer', 'method' => PaymentMethod::class, 'cancelled_at' => 'datetime'];
    }

    public function debt(): BelongsTo
    {
        return $this->belongsTo(BusinessDebt::class, 'business_debt_id');
    }
}
