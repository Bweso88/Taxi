<?php

namespace Database\Factories;

use App\Modules\Fleet\Enums\FuelType;
use App\Modules\Fleet\Enums\VehicleStatus;
use App\Modules\Fleet\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vehicle> */
class VehicleFactory extends Factory
{
    protected $model = Vehicle::class;

    public function definition(): array
    {
        return [
            'plate_number' => strtoupper(fake()->unique()->bothify('###-??-#')),
            'brand' => fake()->randomElement(['Toyota', 'Hyundai', 'Kia', 'Peugeot']),
            'model' => fake()->randomElement(['Corolla', 'Elantra', 'Rio', '301']),
            'color' => 'Vert et blanc',
            'year' => fake()->numberBetween(2012, 2024),
            'fuel_type' => FuelType::Petrol,
            'mileage' => fake()->numberBetween(20000, 200000),
            'status' => VehicleStatus::Active,
        ];
    }
}
