<?php

namespace Database\Factories;

use App\Models\ReservationHold;
use App\Models\VehicleClass;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ReservationHold> */
class ReservationHoldFactory extends Factory
{
    public function definition(): array
    {
        $pickup = now()->addDays(10)->startOfHour();

        return [
            'token' => (string) Str::uuid(),
            'session_id' => 'sample-session',
            'vehicle_class_id' => VehicleClass::factory(),
            'pickup_at' => $pickup,
            'return_at' => $pickup->copy()->addDays(3),
            'trip' => [],
            'total_cents' => 0,
            'expires_at' => now()->addMinutes(15),
        ];
    }
}
