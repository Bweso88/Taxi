<?php

namespace App\Modules\Maintenance\Http\Requests;

use App\Modules\Maintenance\Enums\MaintenanceSystem;
use App\Modules\Maintenance\Enums\MaintenanceType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MaintenanceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(MaintenanceType::class)],
            'performed_on' => ['required', 'date', 'before_or_equal:today'],
            'mileage' => ['nullable', 'integer', 'min:0'],
            'system' => ['nullable', Rule::enum(MaintenanceSystem::class)],
            'description' => ['required', 'string', 'max:255'],
            'part_name' => ['nullable', 'string', 'max:120'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:100'],
            'garage' => ['nullable', 'string', 'max:120'],
            'cost' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'expense_category_id' => ['nullable', 'exists:expense_categories,id'],
            'next_due_on' => ['nullable', 'date', 'after:performed_on'],
            'next_due_mileage' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
