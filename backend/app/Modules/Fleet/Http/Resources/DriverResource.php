<?php

namespace App\Modules\Fleet\Http\Resources;

use App\Modules\Fleet\Models\Driver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Driver */
class DriverResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $vehicle = $this->relationLoaded('currentAssignment') ? $this->currentAssignment?->vehicle : null;

        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->fullName(),
            'phone' => $this->phone,
            'address' => $this->address,
            'id_number' => $this->id_number,
            'license_number' => $this->license_number,
            'license_expires_on' => $this->license_expires_on?->toDateString(),
            'hired_on' => $this->hired_on?->toDateString(),
            'commission_rate' => $this->effectiveCommissionRate(),
            'has_custom_rate' => $this->commission_rate !== null,
            'payment_method' => $this->payment_method?->value,
            'payment_method_label' => $this->payment_method?->label(),
            'payment_account' => $this->payment_account,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'has_account' => $this->user_id !== null,
            'email' => $this->when($request->user()?->isStaff() || $request->user()?->driver?->is($this->resource), fn () => $this->user?->email),
            'current_vehicle' => $this->when($this->relationLoaded('currentAssignment'), fn () => $vehicle ? [
                'id' => $vehicle->id,
                'plate_number' => $vehicle->plate_number,
                'brand' => $vehicle->brand,
                'model' => $vehicle->model,
                'mileage' => $vehicle->mileage,
                'since' => $this->currentAssignment->starts_on->toDateString(),
            ] : null),
            'stats' => $this->when(isset($this->stats), fn () => $this->stats),
        ];
    }
}
