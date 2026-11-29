<?php

namespace App\Modules\Expense\Models;

use App\Modules\Core\Casts\DateOnly;
use App\Modules\Core\Concerns\Auditable;
use App\Modules\Core\Concerns\Cancellable;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Identity\Models\User;
use App\Modules\Maintenance\Models\MaintenanceRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Dépense d'exploitation. Les avances et prêts aux chauffeurs n'en sont PAS : ce sont des
 * créances (voir DriverTransaction).
 *
 * @property int $amount
 */
class Expense extends Model
{
    use Auditable, Cancellable;

    protected $fillable = [
        'date', 'vehicle_id', 'expense_category_id', 'label', 'amount', 'liters', 'unit_price', 'supplier',
        'receipt_path', 'comment', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'date' => DateOnly::class,
            'amount' => 'integer',
            'liters' => 'decimal:2',
            'unit_price' => 'integer',
            'approved_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function scopeBetween(Builder $query, string $from, string $to): Builder
    {
        return $query->whereBetween('date', [$from, $to]);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function maintenanceRecord(): HasOne
    {
        return $this->hasOne(MaintenanceRecord::class);
    }
}
