<?php

namespace App\Modules\Fleet\Http\Resources;

use App\Modules\Fleet\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\URL;

/** @mixin Vehicle */
class VehicleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $driver = $this->relationLoaded('currentAssignment') ? $this->currentAssignment?->driver : null;

        return [
            'id' => $this->id,
            'plate_number' => $this->plate_number,
            'brand' => $this->brand,
            'model' => $this->model,
            'color' => $this->color,
            'year' => $this->year,
            'vin' => $this->vin,
            'acquired_on' => $this->acquired_on?->toDateString(),
            'purchase_price' => $this->purchase_price,
            'fuel_type' => $this->fuel_type->value,
            'fuel_type_label' => $this->fuel_type->label(),
            'mileage' => $this->mileage,
            'oil_change_day' => $this->oil_change_day,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            // Lien signé valable 1 h : la photo reste privée quel que soit le disque.
            'photo_url' => $this->photo_path ? URL::temporarySignedRoute('vehicles.photo', now()->addHour(), ['vehicle' => $this->id]) : null,
            'notes' => $this->notes,
            'current_driver' => $this->when($this->relationLoaded('currentAssignment'), fn () => $driver ? [
                'id' => $driver->id,
                'name' => $driver->fullName(),
                'phone' => $driver->phone,
                'since' => $this->currentAssignment->starts_on->toDateString(),
            ] : null),
            'stats' => $this->when(isset($this->stats), fn () => $this->stats),
        ];
    }
}
