<?php

namespace App\Modules\Maintenance\Http\Resources;

use App\Modules\Maintenance\Models\MaintenanceRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MaintenanceRecord */
class MaintenanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'vehicle' => ['id' => $this->vehicle_id, 'plate_number' => $this->vehicle?->plate_number],
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'system' => $this->system->value,
            'system_label' => $this->system->label(),
            'part_name' => $this->part_name,
            'quantity' => $this->quantity,
            'performed_on' => $this->performed_on->toDateString(),
            'mileage' => $this->mileage,
            'description' => $this->description,
            'garage' => $this->garage,
            'cost' => $this->expense?->isCancelled() ? null : $this->expense?->amount,
            'expense_id' => $this->expense_id,
            'next_due_on' => $this->next_due_on?->toDateString(),
            'next_due_mileage' => $this->next_due_mileage,
        ];
    }
}
