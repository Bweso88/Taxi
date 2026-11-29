<?php

namespace App\Modules\Fleet\Http\Requests;

use App\Modules\Fleet\Enums\FuelType;
use App\Modules\Fleet\Enums\VehicleStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VehicleRequest extends FormRequest
{
    public function rules(): array
    {
        $vehicle = $this->route('vehicle');
        $required = $vehicle ? 'sometimes' : 'required';

        return [
            'plate_number' => [$required, 'string', 'max:20', Rule::unique('vehicles')->ignore($vehicle)],
            'brand' => [$required, 'string', 'max:60'],
            'model' => [$required, 'string', 'max:60'],
            'color' => ['nullable', 'string', 'max:40'],
            'year' => ['nullable', 'integer', 'min:1980', 'max:'.(now()->year + 1)],
            'vin' => ['nullable', 'string', 'max:40', Rule::unique('vehicles')->ignore($vehicle)],
            'acquired_on' => ['nullable', 'date', 'before_or_equal:today'],
            'purchase_price' => ['nullable', 'integer', 'min:0'],
            'fuel_type' => [$required, Rule::enum(FuelType::class)],
            'mileage' => ['nullable', 'integer', 'min:0'],
            // Le statut d'un véhicule existant se change via /status (historise les immobilisations).
            'status' => [$vehicle ? 'prohibited' : 'nullable', Rule::enum(VehicleStatus::class)->except([VehicleStatus::Sold])],
            'photo' => ['nullable', 'image', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('plate_number')) {
            $this->merge(['plate_number' => mb_strtoupper(trim($this->input('plate_number')))]);
        }
    }
}
