<?php

namespace App\Modules\DriverAccount\Http\Resources;

use App\Modules\DriverAccount\Models\DriverTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DriverTransaction */
class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'driver' => ['id' => $this->driver_id, 'name' => $this->driver?->fullName()],
            'date' => $this->date->toDateString(),
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'is_debit' => $this->type->isDebit(),
            'is_system' => $this->type->isSystem(),
            'amount' => $this->amount,
            'reason' => $this->reason,
            'due_on' => $this->due_on?->toDateString(),
            'status' => $this->isCancelled() ? 'cancelled' : $this->status->value,
            'status_label' => $this->isCancelled() ? 'Annulée' : $this->status->label(),
            'cancel_reason' => $this->cancel_reason,
            'recorded_by' => $this->whenLoaded('recorder', fn () => $this->recorder?->name),
            'authorized_by' => $this->whenLoaded('authorizer', fn () => $this->authorizer?->name),
            'created_at' => $this->created_at?->toIso8601String(),
            // Rempli par le grand livre (imputation des remboursements).
            'repaid' => $this->when(isset($this->repaid), fn () => $this->repaid),
            'remaining' => $this->when(isset($this->remaining), fn () => $this->remaining),
        ];
    }
}
