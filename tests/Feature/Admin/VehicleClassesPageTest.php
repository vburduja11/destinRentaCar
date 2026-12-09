<?php

use App\Filament\Resources\VehicleClasses\Pages\EditVehicleClass;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;
use Livewire\Livewire;

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
});

it('lists the classes with rates and the rule 4 deposit fallback', function () {
    $this->actingAs(manager())->get('/admin/vehicle-classes')->assertOk()
        ->assertSeeInOrder(['Toyota Camry', '$79.00', 'Mercedes-Benz C-Class', '$149.00'])
        ->assertSee('Rule 4 deposit');
});

it('edits a rate in dollars and stores cents', function () {
    $this->actingAs(manager());
    $camry = VehicleClass::firstWhere('slug', 'toyota-camry');

    Livewire::test(EditVehicleClass::class, ['record' => $camry->id])
        ->assertSchemaStateSet(['daily_rate_cents' => '79.00'])
        ->fillForm(['daily_rate_cents' => '81.50'])->call('save')->assertHasNoFormErrors();

    expect($camry->fresh()->daily_rate_cents)->toBe(8150);
});

it('lets counter staff view classes but not edit them', function () {
    $this->actingAs(counterStaff());
    $camry = VehicleClass::firstWhere('slug', 'toyota-camry');

    $this->get('/admin/vehicle-classes')->assertOk();
    $this->get("/admin/vehicle-classes/{$camry->id}/edit")->assertForbidden();
});
