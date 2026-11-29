<?php

namespace App\Modules\DriverAccount\Http\Requests;

use App\Modules\DriverAccount\Enums\TransactionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransactionRequest extends FormRequest
{
    public function rules(): array
    {
        $driverRequest = $this->user()?->isDriver();

        return [
            'driver_id' => [$driverRequest ? 'prohibited' : 'required', Rule::exists('drivers', 'id')->whereNull('deleted_at')],
            'type' => ['required', Rule::in(array_map(fn ($t) => $t->value, TransactionType::manual()))],
            'amount' => ['required', 'integer', 'min:1', 'max:50000000'],
            'date' => [$driverRequest ? 'prohibited' : 'required', 'date', 'before_or_equal:today'],
            'reason' => [$driverRequest ? 'required' : 'nullable', 'string', 'max:255'],
            'due_on' => ['nullable', 'date'],
        ];
    }
}
