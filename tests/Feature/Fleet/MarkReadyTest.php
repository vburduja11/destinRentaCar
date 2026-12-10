<?php

use App\Domain\Fleet\CarReady;
use App\Domain\Fleet\VehicleStatus;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\Inspections;
use App\Domain\Reservations\ReservationStatus;
use App\Filament\Pages\InspectionWizard;
use App\Filament\Resources\Vehicles\Pages\ListVehicles;
use App\Filament\Resources\Vehicles\Pages\ViewVehicle;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/* Owner, Dec 10: after cleaning, one tap marks the car Ready (no Edit car form). Counter staff clean, so they may too. */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->car = Vehicle::factory()->for(VehicleClass::firstWhere('name', 'Titan 6 EV golf car'), 'vehicleClass')
        ->create(['plate' => 'SAMPLE21', 'status' => VehicleStatus::Cleaning]);
});

it('marks a car Ready after cleaning from the car page, and logs who did it', function () {
    $clerk = counterStaff();

    Livewire::actingAs($clerk)->test(ViewVehicle::class, ['record' => $this->car->id])
        ->assertSee('Mark ready')
        ->call('markReady')
        ->assertNotified('Titan 6 EV golf car · FL SAMPLE21 is ready')
        ->assertDontSee('Mark ready');

    expect($this->car->fresh()->status)->toBe(VehicleStatus::Available);
    $log = Activity::query()->where('description', 'Marked ready after cleaning')->sole();
    expect($log->causer_id)->toBe($clerk->id)->and($log->subject_id)->toBe($this->car->id);
});

it('marks it Ready straight from its card in the Fleet list', function () {
    Livewire::actingAs(counterStaff())->test(ListVehicles::class)
        ->assertSee('Mark ready')
        ->call('markReady', $this->car->id)
        ->assertNotified('Titan 6 EV golf car · FL SAMPLE21 is ready');

    expect($this->car->fresh()->status)->toBe(VehicleStatus::Available);
});

it('shows the button only for a car in Cleaning, and refuses any other', function () {
    $this->car->update(['status' => VehicleStatus::Maintenance]);

    Livewire::actingAs(manager())->test(ViewVehicle::class, ['record' => $this->car->id])->assertDontSee('Mark ready');
    expect(fn () => app(CarReady::class)->mark($this->car->fresh(), manager()))
        ->toThrow(ValidationException::class, 'Only a car in Cleaning');
});

it('offers Mark ready inside the pickup inspection when the booked car is still in Cleaning, then lists it', function () {
    $this->travelTo('2027-06-11 14:30');
    $r = Reservation::factory()->create(['number' => 'DRC-10481', 'vehicle_class_id' => $this->car->vehicle_class_id,
        'status' => ReservationStatus::Confirmed, 'pickup_at' => now()->addHour(), 'return_at' => now()->addDays(3)]);
    $inspection = app(Inspections::class)->start(readyForPickup($r), InspectionKind::Pickup, owner(), 'test');

    Livewire::actingAs(counterStaff())->test(InspectionWizard::class, ['inspection' => $inspection->id])
        ->assertSeeText('FL SAMPLE21 is being cleaned')
        ->call('markReady', $this->car->id)
        ->assertNotified('Titan 6 EV golf car · FL SAMPLE21 is ready')
        ->tap(fn ($page) => expect($page->instance()->cars()->pluck('id')->all())->toBe([$this->car->id]));
});
