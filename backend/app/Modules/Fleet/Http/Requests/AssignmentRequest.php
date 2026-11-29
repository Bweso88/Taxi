<?php

namespace App\Modules\Fleet\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignmentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'driver_id' => ['required', Rule::exists('drivers', 'id')->whereNull('deleted_at')],
            'starts_on' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
