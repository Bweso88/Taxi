<?php

namespace App\Modules\Revenue\Models;

use App\Modules\Core\Casts\DateOnly;
use App\Modules\Core\Concerns\Auditable;
use App\Modules\Core\Concerns\Cancellable;
use App\Modules\Core\Support\Money;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;
use App\Modules\Revenue\Enums\RevenueStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Recette d'une journée : distingue la recette générée (amount) de l'argent
 * effectivement remis au propriétaire (remitted_amount).
 *
 * @property RevenueStatus $status
 * @property int $amount
 * @property int $remitted_amount
 */
class DailyRevenue extends Model
{
    use Auditable, Cancellable;

    protected $fillable = [
        'date', 'vehicle_id', 'driver_id', 'amount', 'remitted_amount', 'commission_rate', 'start_mileage',
        'end_mileage', 'comment', 'status', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'date' => DateOnly::class,
            'amount' => 'integer',
            'remitted_amount' => 'integer',
            'commission_rate' => 'decimal:2',
            'start_mileage' => 'integer',
            'end_mileage' => 'integer',
            'status' => RevenueStatus::class,
            'validated_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'shortfall_transferred_at' => 'datetime',
        ];
    }

    public function scopeValidated(Builder $query): Builder
    {
        return $query->where('status', RevenueStatus::Validated);
    }

    public function scopeBetween(Builder $query, string $from, string $to): Builder
    {
        return $query->whereBetween('date', [$from, $to]);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** Montant restant à remettre par le chauffeur. */
    public function outstanding(): int
    {
        return max(0, $this->amount - $this->remitted_amount);
    }

    public function commission(): int
    {
        return Money::percent($this->amount, $this->commission_rate);
    }

    public function distance(): ?int
    {
        return $this->start_mileage !== null && $this->end_mileage !== null ? $this->end_mileage - $this->start_mileage : null;
    }
}
