<?php

use App\Filament\Clusters\Settings\Resources\DeliveryZones\Pages\CreateDeliveryZone;
use App\Models\DeliveryZone;
use Database\Seeders\FleetCatalogSeeder;
use Database\Seeders\ZipCodeSeeder;
use Livewire\Livewire;

beforeEach(function () {
    seedSettings();
    $this->seed([FleetCatalogSeeder::class, ZipCodeSeeder::class]);
});

it('lists the places in Settings, with no approval texts', function () {
    $this->actingAs(manager())->get('/admin/settings/locations')->assertOk()
        ->assertSeeInOrder(['Our office', 'Free', 'VPS', 'ECP', 'DTS'])
        ->assertDontSee('Not configured');
});

it('creates a delivery zone and forces ZIPs into it', function () {
    $this->actingAs(manager());

    Livewire::test(CreateDeliveryZone::class)
        ->fillForm(['name' => 'Zone 1', 'min_miles' => 0, 'max_miles' => 10, 'zip_list' => "32550, 32541\n32459"])
        ->call('create')->assertHasNoFormErrors();

    expect(DeliveryZone::firstWhere('name', 'Zone 1')->zips()->pluck('zip')->sort()->values()->all())
        ->toBe(['32459', '32541', '32550']);
});

it('refuses ZIPs outside Florida or already in another zone', function () {
    $this->actingAs(manager());
    DeliveryZone::create(['name' => 'Zone 1', 'min_miles' => 0, 'max_miles' => 10])->zips()->create(['zip' => '32550']);

    Livewire::test(CreateDeliveryZone::class)
        ->fillForm(['name' => 'Zone 2', 'min_miles' => 10, 'max_miles' => 20, 'zip_list' => '32550'])
        ->call('create')->assertHasFormErrors(['zip_list']);

    Livewire::test(CreateDeliveryZone::class)
        ->fillForm(['name' => 'Zone 2', 'min_miles' => 10, 'max_miles' => 20, 'zip_list' => '10001'])
        ->call('create')->assertHasFormErrors(['zip_list']);
});

it('refuses a ring whose far edge is not past its near edge', function () {
    $this->actingAs(manager());

    Livewire::test(CreateDeliveryZone::class)
        ->fillForm(['name' => 'Zone 2', 'min_miles' => 20, 'max_miles' => 10])
        ->call('create')->assertHasFormErrors(['max_miles']);
});
