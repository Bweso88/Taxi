<?php

namespace App\Modules\Identity\Http\Requests;

use App\Modules\Core\Support\Phone;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Création / modification d'un compte administrateur, gestionnaire ou lecteur. */
class UserRequest extends FormRequest
{
    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => [$user ? 'sometimes' : 'required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:30', Rule::unique('users')->ignore($user)],
            'role' => [$user ? 'sometimes' : 'required', Rule::in([Role::Admin->value, Role::Manager->value, Role::Viewer->value])],
            'password' => [$user ? 'nullable' : 'required', Password::min(8)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if (! $this->route('user') && ! $this->filled('email') && ! $this->filled('phone')) {
                $validator->errors()->add('email', 'Indiquez un e-mail ou un téléphone.');
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('email')) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
        if ($this->filled('phone')) {
            $this->merge(['phone' => Phone::normalize($this->input('phone'))]);
        }
    }
}
