<?php

namespace App\Modules\Fleet\Http\Resources;

use App\Modules\Fleet\Models\VehicleAssignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin VehicleAssignment */
class AssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'vehicle' => ['id' => $this->vehicle_id, 'plate_number' => $this->vehicle?->plate_number],
            'driver' => ['id' => $this->driver_id, 'name' => $this->driver?->fullName()],
            'starts_on' => $this->starts_on->toDateString(),
            'ends_on' => $this->ends_on?->toDateString(),
            'is_current' => $this->ends_on === null,
            'notes' => $this->notes,
        ];
    }
}
