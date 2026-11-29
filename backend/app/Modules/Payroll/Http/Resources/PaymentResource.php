<?php

namespace App\Modules\Payroll\Http\Resources;

use App\Modules\Payroll\Models\DriverPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DriverPayment */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'payroll_id' => $this->driver_payroll_id,
            'driver' => $this->whenLoaded('driver', fn () => ['id' => $this->driver_id, 'name' => $this->driver?->fullName()]),
            'period' => $this->whenLoaded('payroll', fn () => $this->payroll->period->format('Y-m')),
            'paid_on' => $this->paid_on->toDateString(),
            'amount' => $this->amount,
            'method' => $this->method->value,
            'method_label' => $this->method->label(),
            'reference' => $this->reference,
            'receipt_number' => $this->receipt_number,
            'status' => $this->isCancelled() ? 'cancelled' : 'paid',
            'cancel_reason' => $this->cancel_reason,
        ];
    }
}
