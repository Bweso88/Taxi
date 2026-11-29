<?php

namespace Database\Factories;

use App\Modules\Fleet\Enums\DriverStatus;
use App\Modules\Fleet\Models\Driver;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Driver> */
class DriverFactory extends Factory
{
    protected $model = Driver::class;

    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'phone' => '+2420'.fake()->unique()->numerify('########'),
            'license_number' => fake()->bothify('PC-#######'),
            'license_expires_on' => now()->addYears(2)->toDateString(),
            'hired_on' => now()->subYear()->toDateString(),
            'status' => DriverStatus::Active,
        ];
    }
}
