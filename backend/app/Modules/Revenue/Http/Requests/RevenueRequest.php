<?php

namespace App\Modules\Revenue\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RevenueRequest extends FormRequest
{
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $declaring = $this->user()?->isDriver();

        return [
            'date' => [$creating ? 'required' : 'prohibited', 'date', 'before_or_equal:today'],
            'vehicle_id' => [$creating && ! $declaring ? 'required' : 'prohibited', Rule::exists('vehicles', 'id')->whereNull('deleted_at')],
            'driver_id' => [$creating && ! $declaring ? 'nullable' : 'prohibited', Rule::exists('drivers', 'id')->whereNull('deleted_at')],
            // Remise d'enveloppes : du period_start au date (dernier jour), une enveloppe par jour.
            'period_start' => [$creating ? 'nullable' : 'prohibited', 'date', 'before_or_equal:date'],
            'envelopes' => ['nullable', 'integer', 'min:1', 'max:31'],
            'amount' => [$creating ? 'required' : 'sometimes', 'integer', 'min:0', 'max:10000000'],
            'remitted_amount' => ['nullable', 'integer', 'min:0'],
            'start_mileage' => ['nullable', 'integer', 'min:0'],
            'end_mileage' => ['nullable', 'integer', 'min:0', 'gte:start_mileage'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return ['end_mileage.gte' => 'Le kilométrage d\'arrivée doit être supérieur ou égal au kilométrage de départ.'];
    }
}
