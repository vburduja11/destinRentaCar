<?php

namespace Database\Factories;

use App\Domain\Fleet\VehicleCategory;
use App\Models\VehicleClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VehicleClass> */
class VehicleClassFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Sample class '.fake()->unique()->numberBetween(1, 99999);

        return [
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'make' => 'Toyota',
            'category' => VehicleCategory::Sedan,
            'daily_rate_cents' => 7900,
        ];
    }
}
