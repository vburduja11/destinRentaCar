<?php

namespace Database\Factories;

use App\Domain\Fleet\VehicleCostType;
use App\Models\Vehicle;
use App\Models\VehicleCost;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<VehicleCost> */
class VehicleCostFactory extends Factory
{
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'type' => VehicleCostType::Service,
            'amount_cents' => 4500,
            'incurred_on' => now()->toDateString(),
            'vendor' => 'Sample Auto Care',
        ];
    }
}
