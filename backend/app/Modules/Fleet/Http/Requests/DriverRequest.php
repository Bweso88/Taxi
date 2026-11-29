<?php

namespace App\Modules\Fleet\Http\Requests;

use App\Modules\Core\Support\Phone;
use App\Modules\Fleet\Enums\DriverStatus;
use App\Modules\Fleet\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class DriverRequest extends FormRequest
{
    public function rules(): array
    {
        $driver = $this->route('driver');
        $required = $driver ? 'sometimes' : 'required';

        return [
            'first_name' => [$required, 'string', 'max:80'],
            'last_name' => [$required, 'string', 'max:80'],
            'phone' => [$required, 'string', 'max:30', Rule::unique('users', 'phone')->ignore($driver?->user_id)],
            'address' => ['nullable', 'string', 'max:255'],
            'id_number' => ['nullable', 'string', 'max:40'],
            'license_number' => ['nullable', 'string', 'max:40'],
            'license_expires_on' => ['nullable', 'date'],
            'hired_on' => ['nullable', 'date', 'before_or_equal:today'],
            'commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'payment_account' => ['nullable', 'string', 'max:60'],
            'status' => ['sometimes', Rule::enum(DriverStatus::class)],
            // Compte de connexion à l'application chauffeur (facultatif).
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($driver?->user_id)],
            'password' => ['nullable', Password::min(8)],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $this->merge(['phone' => Phone::normalize($this->input('phone'))]);
        }
        if ($this->filled('email')) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }
}
