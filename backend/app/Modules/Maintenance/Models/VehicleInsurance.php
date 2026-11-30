<?php

namespace App\Modules\Maintenance\Models;

use App\Modules\Core\Casts\DateOnly;
use App\Modules\Core\Concerns\Auditable;
use App\Modules\Expense\Models\Expense;
use App\Modules\Fleet\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class VehicleInsurance extends Model
{
    use Auditable;

    protected $fillable = ['vehicle_id', 'insurer', 'policy_number', 'starts_on', 'ends_on', 'amount', 'expense_id', 'notes', 'recorded_by'];

    protected function casts(): array
    {
        return ['starts_on' => DateOnly::class, 'ends_on' => DateOnly::class, 'amount' => 'integer'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /** Jours restants avant la fin (négatif = expirée). */
    public function daysLeft(): int
    {
        return (int) Carbon::today()->diffInDays($this->ends_on, false);
    }
}
