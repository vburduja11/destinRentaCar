<?php

namespace App\Domain\Fleet\Actions;

use App\Domain\Fleet\VehicleCostType;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCost;
use Illuminate\Support\Facades\Gate;

class AddVehicleCost
{
    public function handle(User $user, Vehicle $vehicle, VehicleCostType $type, int $amountCents, string $incurredOn, ?string $vendor = null, ?string $notes = null): VehicleCost
    {
        Gate::forUser($user)->authorize('update', $vehicle);

        return $vehicle->costs()->create([
            'type' => $type, 'amount_cents' => $amountCents, 'incurred_on' => $incurredOn,
            'vendor' => $vendor, 'notes' => $notes, 'created_by' => $user->id,
        ]);
    }
}
