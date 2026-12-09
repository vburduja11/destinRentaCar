<?php

namespace Database\Factories;

use App\Domain\Reservations\ReservationStatus;
use App\Models\Reservation;
use App\Models\VehicleClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Reservation> */
class ReservationFactory extends Factory
{
    public function definition(): array
    {
        $pickup = now()->addDays(10)->startOfHour();

        return [
            'status' => ReservationStatus::Confirmed,
            'source' => 'web',
            'vehicle_class_id' => VehicleClass::factory(),
            'pickup_at' => $pickup,
            'return_at' => $pickup->copy()->addDays(3),
            'days' => 3,
        ];
    }
}
