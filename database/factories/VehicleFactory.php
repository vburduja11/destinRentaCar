<?php

namespace Database\Factories;

use App\Domain\Fleet\VehicleStatus;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vehicle> */
class VehicleFactory extends Factory
{
    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 99999);

        return [
            'vehicle_class_id' => VehicleClass::factory(),
            'unit_number' => 'Unit '.$n,
            'plate' => 'SAMPLE'.$n,
            'status' => VehicleStatus::Available,
            'odometer' => 12480,
            'fuel_type' => 'Gas',
        ];
    }
}
