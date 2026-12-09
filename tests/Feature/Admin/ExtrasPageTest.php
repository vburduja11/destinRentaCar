<?php

use App\Filament\Resources\Addons\Pages\ManageExtras;
use App\Models\Addon;
use Database\Seeders\FleetCatalogSeeder;
use Livewire\Livewire;

/* Figma A11 Extras & equipment. */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->seat = Addon::firstWhere('slug', 'child-seat');
    $this->seat->units()->createMany([
        ['label' => 'Seat #1', 'kind' => 'Rear-facing', 'status' => 'available', 'expires_on' => '2031-03-01'],
        ['label' => 'Seat #2', 'kind' => 'Booster', 'status' => 'damaged', 'expires_on' => '2030-01-01'],
    ]);
});

it('shows the catalog cards with stock and no approval texts', function () {
    $this->actingAs(manager())->get('/admin/addons')->assertOk()
        ->assertSeeInOrder(['Extras &amp; equipment', 'The catalog renters see, and every unit you own.'], false)
        ->assertSeeInOrder(['Child seat', '1 available', 'Beach chairs', 'Cooler', 'Umbrella'])
        ->assertDontSee('Price to be confirmed')
        ->assertSee('Add extra');
});

it('shows the units of the chosen extra with type, status and seat expiry', function () {
    $this->actingAs(manager());

    Livewire::test(ManageExtras::class)
        ->assertSeeInOrder(['Child seat units', 'Seat #1', 'Rear-facing', 'Available', 'Mar 2031', 'Seat #2', 'Damaged'])
        ->call('selectAddon', Addon::firstWhere('slug', 'cooler')->id)
        ->assertSee('Cooler units')->assertDontSee('Seat #1');
});

it('adds a unit and changes its status', function () {
    $this->actingAs(manager());

    Livewire::test(ManageExtras::class)
        ->callAction('addUnit', ['label' => 'Seat #3', 'kind' => 'Forward-facing', 'status' => 'available', 'expires_on' => '2032-08-01'])
        ->assertHasNoActionErrors();

    $unit = $this->seat->units()->firstWhere('label', 'Seat #3');
    expect($unit->kind)->toBe('Forward-facing');

    Livewire::test(ManageExtras::class)
        ->callAction('editUnit', ['label' => 'Seat #3', 'status' => 'cleaning'], ['unit' => $unit->id])
        ->assertHasNoActionErrors();

    expect($unit->fresh()->status->value)->toBe('cleaning');
});

it('lets counter staff look but not change extras', function () {
    $this->actingAs(counterStaff());

    $this->get('/admin/addons')->assertOk()->assertDontSee('Add extra')->assertDontSee('Add unit');
    $this->get('/admin/addons/create')->assertForbidden();
});
