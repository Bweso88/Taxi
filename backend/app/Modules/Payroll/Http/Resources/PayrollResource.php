<?php

namespace App\Modules\Payroll\Http\Resources;

use App\Modules\Payroll\Models\DriverPayroll;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DriverPayroll */
class PayrollResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'driver' => ['id' => $this->driver_id, 'name' => $this->driver?->fullName()],
            'period' => $this->period->format('Y-m'),
            'period_label' => $this->period->locale('fr')->translatedFormat('F Y'),
            'gross_revenue' => $this->gross_revenue,
            'commission' => $this->commission_amount,
            'deductions' => $this->deductions_amount,
            'net' => $this->net_amount,
            'paid' => $this->paid_amount,
            'remaining' => $this->remaining(),
            'carried_debt' => $this->carried_debt,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'details' => $this->details,
            'validated_at' => $this->validated_at?->toIso8601String(),
            'validated_by' => $this->whenLoaded('validator', fn () => $this->validator?->name),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
        ];
    }
}
