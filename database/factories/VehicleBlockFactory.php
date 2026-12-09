<?php

namespace Database\Factories;

use App\Models\Vehicle;
use App\Models\VehicleBlock;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VehicleBlock> */
class VehicleBlockFactory extends Factory
{
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(2),
            'reason' => 'Oil change',
        ];
    }
}
