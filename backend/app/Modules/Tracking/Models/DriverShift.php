<?php

namespace App\Modules\Tracking\Models;

use App\Modules\Fleet\Models\Driver;
use App\Modules\Fleet\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Période de service d'un chauffeur : la position n'est envoyée que pendant le service. */
class DriverShift extends Model
{
    protected $fillable = ['driver_id', 'vehicle_id', 'started_at', 'ended_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withTrashed();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function points(): HasMany
    {
        return $this->hasMany(LocationPoint::class)->orderBy('recorded_at');
    }
}
