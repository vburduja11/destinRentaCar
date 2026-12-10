<?php

use App\Domain\Drivers\DriverStatus;
use App\Domain\Fleet\VehicleStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\DriverApproval;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Livewire\Admin\NotificationBell;
use App\Models\Driver;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;
use Livewire\Livewire;

/* The top bar bell lists what needs staff now (the dashboard's "Needs you" queues, plus cars waiting in Cleaning). */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo('2027-06-11 14:30');
    $this->actingAs(counterStaff());
});

it('says all clear with no badge when nothing is waiting', function () {
    Livewire::test(NotificationBell::class)
        ->assertSee('Nothing needs you right now')
        ->assertDontSee('data-bell-count', false);
});

it('counts every waiting item on the bell and links each one to its list', function () {
    Driver::create(['name' => 'Sam R. Ortiz', 'dob' => '1992-02-02', 'license_number' => 'S000', 'license_state' => 'Florida, USA', 'license_expires' => '2030-02-02', 'status' => DriverStatus::Pending]);
    Reservation::factory()->create(['number' => 'DRC-10490', 'status' => ReservationStatus::CheckedOut, 'pickup_at' => now()->subDays(3), 'return_at' => now()->subHours(2)]);
    Vehicle::factory()->for(VehicleClass::firstWhere('name', 'Titan 6 EV golf car'), 'vehicleClass')->create(['plate' => 'SAMPLE21', 'status' => VehicleStatus::Cleaning]);

    Livewire::test(NotificationBell::class)
        ->assertSee('data-bell-count="3"', false)
        ->assertSeeInOrder(['Licenses to review', '1', 'Overdue returns', '1', 'Cars to mark ready', '1'])
        ->assertSee(DriverApproval::getUrl(), false)
        ->assertSee(VehicleResource::getUrl('index', ['status' => 'cleaning']), false)
        ->assertDontSee('Nothing needs you right now');
});

it('sits in the admin top bar on every page', function () {
    $this->get(Dashboard::getUrl())->assertOk()->assertSeeLivewire(NotificationBell::class);
});
