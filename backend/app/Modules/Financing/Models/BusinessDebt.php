<?php

namespace App\Modules\Financing\Models;

use App\Modules\Core\Casts\DateOnly;
use App\Modules\Core\Concerns\Auditable;
use App\Modules\Core\Concerns\Cancellable;
use App\Modules\Fleet\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Dette de l'entreprise envers un créancier. Le remboursement du capital n'est pas une dépense
 * d'exploitation ; les intérêts (total à rembourser − capital) sont une charge financière.
 *
 * @property int $principal
 * @property int $total_to_repay
 */
class BusinessDebt extends Model
{
    use Auditable, Cancellable;

    protected $fillable = ['creditor', 'creditor_phone', 'purpose', 'vehicle_id', 'principal', 'total_to_repay', 'started_on', 'notes', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'started_on' => DateOnly::class,
            'principal' => 'integer',
            'total_to_repay' => 'integer',
            'cancelled_at' => 'datetime',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function installments(): HasMany
    {
        return $this->hasMany(DebtInstallment::class)->orderBy('due_on')->orderBy('number');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DebtPayment::class)->latest('paid_on')->latest('id');
    }

    public function interest(): int
    {
        return max(0, $this->total_to_repay - $this->principal);
    }
}
