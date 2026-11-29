<?php

namespace App\Modules\DriverAccount\Models;

use App\Modules\Core\Casts\DateOnly;
use App\Modules\Core\Concerns\Auditable;
use App\Modules\Core\Concerns\Cancellable;
use App\Modules\DriverAccount\Enums\TransactionStatus;
use App\Modules\DriverAccount\Enums\TransactionType;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property TransactionType $type
 * @property TransactionStatus $status
 * @property int $amount
 */
class DriverTransaction extends Model
{
    use Auditable, Cancellable;

    protected $fillable = [
        'driver_id', 'date', 'type', 'amount', 'reason', 'due_on', 'status', 'daily_revenue_id',
        'driver_payroll_id', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'date' => DateOnly::class,
            'due_on' => DateOnly::class,
            'amount' => 'integer',
            'type' => TransactionType::class,
            'status' => TransactionStatus::class,
            'authorized_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** Opérations prises en compte dans le solde : validées et non annulées. */
    public function scopeEffective(Builder $query): Builder
    {
        return $query->active()->where('status', TransactionStatus::Approved);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function authorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    /** Montant signé : positif = le chauffeur doit, négatif = remboursé. */
    public function signedAmount(): int
    {
        return $this->type->isDebit() ? $this->amount : -$this->amount;
    }

    /** Date à partir de laquelle la créance peut être retenue sur la commission. */
    public function effectiveDueDate(): string
    {
        return ($this->due_on ?? $this->date)->toDateString();
    }
}
