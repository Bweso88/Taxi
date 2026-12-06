<?php

namespace App\Modules\Revenue\Http\Resources;

use App\Modules\Revenue\Models\DailyRevenue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DailyRevenue */
class RevenueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $commission = $this->commission();

        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'period_start' => $this->period_start?->toDateString(),
            'envelopes' => $this->envelopes,
            'vehicle' => ['id' => $this->vehicle_id, 'plate_number' => $this->vehicle?->plate_number],
            'driver' => ['id' => $this->driver_id, 'name' => $this->driver?->fullName()],
            'amount' => $this->amount,
            'remitted_amount' => $this->remitted_amount,
            'outstanding' => $this->outstanding(),
            'shortfall_transferred' => $this->shortfall_transferred_at !== null,
            'commission_rate' => (float) $this->commission_rate,
            'driver_share' => $commission,
            'owner_share' => $this->amount - $commission,
            'start_mileage' => $this->start_mileage,
            'end_mileage' => $this->end_mileage,
            'distance' => $this->distance(),
            'comment' => $this->comment,
            'status' => $this->isCancelled() ? 'cancelled' : $this->status->value,
            'status_label' => $this->isCancelled() ? 'Annulée' : $this->status->label(),
            'cancel_reason' => $this->cancel_reason,
            'recorded_by' => $this->whenLoaded('recorder', fn () => $this->recorder?->name),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
