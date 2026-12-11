<?php

use App\Enums\StaffRole;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\ProductionSeeder;

/* scripts/server-init.sh --seed: the first seed on the server. Roles, the Owner, the settings and the catalog; no samples. */

it('seeds roles, the owner, the settings and the catalog, and no sample data', function () {
    config(['admin.email' => 'owner@example.com', 'admin.password' => 'a-long-password-1', 'admin.name' => 'Jordan A. Reyes']);

    $this->seed(ProductionSeeder::class);

    expect(User::query()->where('email', 'owner@example.com')->first()?->hasRole(StaffRole::Owner->value))->toBeTrue()
        ->and(Setting::query()->count())->toBeGreaterThan(0)
        ->and(VehicleClass::query()->count())->toBe(10)
        ->and(Vehicle::query()->count())->toBe(0)
        ->and(Reservation::query()->count())->toBe(0)
        // Sample prices and answers never land in production settings.
        ->and(Setting::query()->whereNotNull('value')->where('value', 'like', '%555%')->exists())->toBeFalse();
});
