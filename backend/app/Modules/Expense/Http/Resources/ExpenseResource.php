<?php

namespace App\Modules\Expense\Http\Resources;

use App\Modules\Expense\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Expense */
class ExpenseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'vehicle' => $this->vehicle_id ? ['id' => $this->vehicle_id, 'plate_number' => $this->vehicle?->plate_number] : null,
            'category' => [
                'id' => $this->expense_category_id,
                'name' => $this->category?->name,
                'group' => $this->category?->group->value,
                'group_label' => $this->category?->group->label(),
            ],
            'label' => $this->label,
            'amount' => $this->amount,
            'liters' => $this->liters !== null ? (float) $this->liters : null,
            'unit_price' => $this->unit_price,
            'supplier' => $this->supplier,
            'comment' => $this->comment,
            'has_receipt' => $this->receipt_path !== null,
            'is_approved' => $this->approved_at !== null,
            'status' => $this->isCancelled() ? 'cancelled' : ($this->approved_at ? 'approved' : 'pending'),
            'cancel_reason' => $this->cancel_reason,
            'recorded_by' => $this->whenLoaded('recorder', fn () => $this->recorder?->name),
            'from_maintenance' => $this->whenLoaded('maintenanceRecord', fn () => $this->maintenanceRecord !== null),
        ];
    }
}
