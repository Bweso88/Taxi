<?php

namespace App\Modules\Maintenance\Models;

use App\Modules\Core\Casts\DateOnly;
use App\Modules\Core\Concerns\Auditable;
use App\Modules\Expense\Models\Expense;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Maintenance\Enums\MaintenanceSystem;
use App\Modules\Maintenance\Enums\MaintenanceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property MaintenanceType $type
 * @property MaintenanceSystem $system
 */
class MaintenanceRecord extends Model
{
    use Auditable;

    protected $fillable = [
        'vehicle_id', 'type', 'system', 'part_name', 'quantity', 'performed_on', 'mileage', 'description', 'garage', 'expense_id',
        'next_due_on', 'next_due_mileage', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => MaintenanceType::class,
            'system' => MaintenanceSystem::class,
            'quantity' => 'integer',
            'performed_on' => DateOnly::class,
            'next_due_on' => DateOnly::class,
            'mileage' => 'integer',
            'next_due_mileage' => 'integer',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }
}
