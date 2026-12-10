<?php

use App\Domain\Fleet\VehicleStatus;
use App\Models\Addon;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;

/* Figma A09, A09b and A11 in a real browser: chips, tabs and Filament modals work, no JS errors. */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    Vehicle::factory()->for(VehicleClass::firstWhere('slug', 'ford-mustang'), 'vehicleClass')->create(['unit_number' => 'Unit 3', 'plate' => 'MUS003']);
    Vehicle::factory()->for(VehicleClass::firstWhere('slug', 'ford-expedition-max'), 'vehicleClass')->create(['unit_number' => 'Unit 7', 'plate' => 'EXP007', 'status' => VehicleStatus::Rented]);
});

it('filters the fleet cards with the chips (1440)', function () {
    $this->actingAs(manager());

    visit('/admin/vehicles')->resize(1440, 1024)
        ->assertSee('FL MUS003')->assertSee('FL EXP007')
        ->click('SUVs')->assertDontSee('FL MUS003')->assertSee('FL EXP007')
        ->click('All classes')->click('Ready')->assertSee('FL MUS003')->assertDontSee('FL EXP007')
        ->assertNoJavaScriptErrors()->assertNoConsoleLogs();
});

it('adds a cost from the vehicle detail and shows it in the Costs tab', function () {
    $this->actingAs(manager());
    $car = Vehicle::firstWhere('unit_number', 'Unit 3');

    visit("/admin/vehicles/{$car->id}")->resize(1440, 1024)
        ->assertSee('Ford Mustang · FL MUS003')
        ->click('Add cost')
        ->fill('[id$="amount"]', '89.00')
        ->click('Save cost')
        ->assertSee('Cost saved')
        ->click('[role=tab]:has-text("Costs")')
        ->assertSee('$89.00')
        ->assertNoJavaScriptErrors();
});

it('switches extras and adds a unit (1440)', function () {
    $this->actingAs(manager());

    visit('/admin/addons')->resize(1440, 1024)
        ->assertSee('Child seat units')
        ->click('[role=tab]:has-text("Cooler")')
        ->assertSee('Cooler units')
        ->click('Add unit')
        ->fill('[id$="label"]', 'Cooler #9')
        ->click('[type=submit]:has-text("Submit")')
        ->assertSee('Cooler #9')
        ->assertNoJavaScriptErrors();

    expect(Addon::firstWhere('slug', 'cooler')->units()->where('label', 'Cooler #9')->exists())->toBeTrue();
});

it('lays the fleet out on a phone without sideways scrolling (390)', function () {
    $this->actingAs(counterStaff());

    visit('/admin/vehicles')->resize(390, 844)
        ->assertSee('FL MUS003')->assertDontSee('Add car')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavaScriptErrors();
});

it('updates the top bar bell as soon as a car is marked ready, without a reload', function () {
    Vehicle::query()->where('plate', 'MUS003')->update(['status' => VehicleStatus::Cleaning]);
    $this->actingAs(counterStaff());

    visit('/admin/vehicles')->resize(1440, 1024)
        ->assertAttribute('[aria-haspopup="true"][aria-label^="Notifications"]', 'aria-label', 'Notifications: 1 item needs you')
        ->click('Mark ready')
        ->wait(1)
        ->assertAttribute('[aria-haspopup="true"][aria-label^="Notifications"]', 'aria-label', 'Notifications: nothing needs you')
        ->assertNoJavaScriptErrors();
});
