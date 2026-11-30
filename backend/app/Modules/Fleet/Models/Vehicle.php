<?php

namespace App\Modules\Fleet\Models;

use App\Modules\Core\Casts\DateOnly;
use App\Modules\Core\Concerns\Auditable;
use App\Modules\Expense\Models\Expense;
use App\Modules\Fleet\Enums\FuelType;
use App\Modules\Fleet\Enums\VehicleStatus;
use App\Modules\Maintenance\Models\MaintenanceRecord;
use App\Modules\Revenue\Models\DailyRevenue;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property VehicleStatus $status
 * @property FuelType $fuel_type
 */
#[UseFactory(VehicleFactory::class)]
class Vehicle extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    /** Valeurs par défaut identiques à celles de la base. */
    protected $attributes = ['status' => VehicleStatus::Active->value];

    protected $fillable = [
        'plate_number', 'brand', 'model', 'color', 'year', 'vin', 'acquired_on', 'purchase_price',
        'fuel_type', 'mileage', 'oil_change_day', 'oil_schedule_since', 'status', 'photo_path', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'acquired_on' => DateOnly::class,
            'status' => VehicleStatus::class,
            'fuel_type' => FuelType::class,
            'year' => 'integer',
            'mileage' => 'integer',
            'oil_change_day' => 'integer',
            'oil_schedule_since' => DateOnly::class,
            'purchase_price' => 'integer',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(VehicleAssignment::class)->latest('starts_on')->latest('id');
    }

    public function currentAssignment(): HasOne
    {
        return $this->hasOne(VehicleAssignment::class)->whereNull('ends_on');
    }

    public function downtimes(): HasMany
    {
        return $this->hasMany(VehicleDowntime::class)->latest('starts_on');
    }

    public function revenues(): HasMany
    {
        return $this->hasMany(DailyRevenue::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function maintenanceRecords(): HasMany
    {
        return $this->hasMany(MaintenanceRecord::class)->latest('performed_on');
    }

    public function displayName(): string
    {
        return "{$this->plate_number} · {$this->brand} {$this->model}";
    }
}
