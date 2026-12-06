<?php

namespace App\Modules\Tracking\Models;

use Illuminate\Database\Eloquent\Model;

class LocationPoint extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['driver_id', 'driver_shift_id', 'latitude', 'longitude', 'accuracy', 'speed', 'recorded_at'];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'accuracy' => 'float', 'speed' => 'float', 'recorded_at' => 'datetime'];
    }
}
