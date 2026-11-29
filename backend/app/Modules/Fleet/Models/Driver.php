<?php

namespace App\Modules\Fleet\Models;

use App\Modules\Core\Casts\DateOnly;
use App\Modules\Core\Concerns\Auditable;
use App\Modules\Core\Models\Setting;
use App\Modules\DriverAccount\Models\DriverTransaction;
use App\Modules\Fleet\Enums\DriverStatus;
use App\Modules\Fleet\Enums\PaymentMethod;
use App\Modules\Identity\Models\User;
use App\Modules\Payroll\Models\DriverPayment;
use App\Modules\Payroll\Models\DriverPayroll;
use App\Modules\Revenue\Models\DailyRevenue;
use Database\Factories\DriverFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property DriverStatus $status
 */
#[UseFactory(DriverFactory::class)]
class Driver extends Model
{
    use Auditable, HasFactory, SoftDeletes;

    /** Valeurs par défaut identiques à celles de la base. */
    protected $attributes = ['status' => DriverStatus::Active->value];

    protected $fillable = [
        'user_id', 'first_name', 'last_name', 'phone', 'address', 'id_number', 'license_number',
        'license_expires_on', 'hired_on', 'commission_rate', 'payment_method', 'payment_account', 'status',
    ];

    protected function casts(): array
    {
        return [
            'license_expires_on' => DateOnly::class,
            'hired_on' => DateOnly::class,
            'commission_rate' => 'decimal:2',
            'status' => DriverStatus::class,
            'payment_method' => PaymentMethod::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(VehicleAssignment::class)->latest('starts_on')->latest('id');
    }

    public function currentAssignment(): HasOne
    {
        return $this->hasOne(VehicleAssignment::class)->whereNull('ends_on');
    }

    public function revenues(): HasMany
    {
        return $this->hasMany(DailyRevenue::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(DriverTransaction::class);
    }

    public function payrolls(): HasMany
    {
        return $this->hasMany(DriverPayroll::class)->latest('period');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DriverPayment::class)->latest('paid_on');
    }

    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    /** Taux applicable : celui du chauffeur, sinon le taux par défaut des paramètres. */
    public function effectiveCommissionRate(): float
    {
        return $this->commission_rate !== null ? (float) $this->commission_rate : Setting::defaultCommissionRate();
    }
}
