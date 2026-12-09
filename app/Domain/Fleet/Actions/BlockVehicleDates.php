<?php

namespace App\Domain\Fleet\Actions;

use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleBlock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Takes the car out of rental for a time. Times arrive in UTC. Overlaps with bookings are checked in Phase 4. */
class BlockVehicleDates
{
    public function handle(User $user, Vehicle $vehicle, Carbon $startsAt, Carbon $endsAt, string $reason): VehicleBlock
    {
        Gate::forUser($user)->authorize('update', $vehicle);

        if (! $endsAt->greaterThan($startsAt)) {
            throw ValidationException::withMessages(['ends_at' => 'The end must be after the start.']);
        }

        return $vehicle->blocks()->create([
            'starts_at' => $startsAt, 'ends_at' => $endsAt, 'reason' => $reason, 'created_by' => $user->id,
        ]);
    }
}
