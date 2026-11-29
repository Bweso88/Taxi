<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Casts\DateOnly;
use App\Modules\Core\Concerns\Auditable;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Identity\Models\User;
use App\Modules\Payroll\Enums\PayrollStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rémunération mensuelle validée (arrêtée) d'un chauffeur. Une seule par chauffeur et par mois.
 *
 * @property PayrollStatus $status
 * @property int $net_amount
 * @property int $paid_amount
 */
class DriverPayroll extends Model
{
    use Auditable;

    protected $fillable = [
        'driver_id', 'period', 'gross_revenue', 'commission_amount', 'deductions_amount', 'net_amount',
        'paid_amount', 'carried_debt', 'status', 'details', 'validated_by', 'validated_at',
    ];

    protected function casts(): array
    {
        return [
            'period' => DateOnly::class,
            'gross_revenue' => 'integer',
            'commission_amount' => 'integer',
            'deductions_amount' => 'integer',
            'net_amount' => 'integer',
            'paid_amount' => 'integer',
            'carried_debt' => 'integer',
            'status' => PayrollStatus::class,
            'details' => 'array',
            'validated_at' => 'datetime',
        ];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withTrashed();
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DriverPayment::class)->latest('paid_on');
    }

    public function remaining(): int
    {
        return max(0, $this->net_amount - $this->paid_amount);
    }
}
