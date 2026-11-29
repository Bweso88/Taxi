<?php

namespace App\Modules\Fleet\Models;

use App\Modules\Core\Casts\DateOnly;
use App\Modules\Core\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Période d'immobilisation (panne, maintenance…) ; ends_on null = toujours immobilisé. */
class VehicleDowntime extends Model
{
    use Auditable;

    protected $fillable = ['vehicle_id', 'starts_on', 'ends_on', 'reason', 'recorded_by'];

    protected function casts(): array
    {
        return ['starts_on' => DateOnly::class, 'ends_on' => DateOnly::class];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** Nombre de jours d'immobilisation compris dans l'intervalle [from, to] (bornes incluses). */
    public function daysWithin(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $start = CarbonImmutable::parse($this->starts_on)->max($from);
        $end = CarbonImmutable::parse($this->ends_on ?? CarbonImmutable::today())->min($to)->min(CarbonImmutable::today());

        return $end->lt($start) ? 0 : (int) $start->diffInDays($end) + 1;
    }
}
