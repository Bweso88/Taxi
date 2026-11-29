<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Core\Casts\DateOnly;
use App\Modules\Core\Concerns\Auditable;
use App\Modules\Core\Concerns\Cancellable;
use App\Modules\Fleet\Enums\PaymentMethod;
use App\Modules\Fleet\Models\Driver;
use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property PaymentMethod $method
 * @property int $amount
 */
class DriverPayment extends Model
{
    use Auditable, Cancellable;

    protected $fillable = ['driver_payroll_id', 'driver_id', 'paid_on', 'amount', 'method', 'reference', 'receipt_number', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'paid_on' => DateOnly::class,
            'amount' => 'integer',
            'method' => PaymentMethod::class,
            'cancelled_at' => 'datetime',
        ];
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(DriverPayroll::class, 'driver_payroll_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
