<?php

use App\Domain\Fleet\VehicleStatus;
use App\Models\ReservationHold;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Support\Facades\Process;

/*
 * Spec: "two customers book the last minivan at once → exactly one wins". Two real PHP processes
 * try to hold the same car; each waits inside the lock long enough that they truly overlap.
 */

afterEach(fn () => $this->artisan('migrate:fresh'));

it('gives the last minivan to exactly one of two customers booking at the same moment', function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    setPolicy('money.sales_tax_bps', 750);
    $minivan = VehicleClass::firstWhere('slug', 'chrysler-pacifica');
    Vehicle::factory()->for($minivan, 'vehicleClass')->create(['status' => VehicleStatus::Available]);

    $env = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'testing', 'DB_URL' => '', 'CACHE_STORE' => 'array', 'DRC_HOLD_LOCK_DELAY_MS' => '400'];
    $results = Process::concurrently(function ($pool) use ($env, $minivan) {
        foreach (['customer-a', 'customer-b'] as $who) {
            $pool->path(base_path())->env($env)->command([PHP_BINARY, 'tests/Concurrency/place-hold.php', (string) $minivan->id, $who]);
        }
    });

    $outputs = collect($results)->map(fn ($r) => trim($r->output()))->sort()->values()->all();

    expect($outputs)->toBe(['LOST', 'WON'])
        ->and(ReservationHold::count())->toBe(1);
});
