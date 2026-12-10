<?php

namespace App\Domain\Fleet;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** "Mark ready" (owner, Dec 10): after cleaning, one tap puts a car back to Ready. Logged. */
final class CarReady
{
    public function mark(Vehicle $vehicle, User $by): Vehicle
    {
        if (! $by->can('fleet.view')) {
            throw new AuthorizationException;
        }
        if ($vehicle->status !== VehicleStatus::Cleaning) {
            throw ValidationException::withMessages(['status' => 'Only a car in Cleaning can be marked ready here. Use Edit car for other changes.']);
        }
        $vehicle->update(['status' => VehicleStatus::Available]);
        activity()->performedOn($vehicle)->causedBy($by)->log('Marked ready after cleaning');

        return $vehicle;
    }
}
