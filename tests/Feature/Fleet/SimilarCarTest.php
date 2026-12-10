<?php

use App\Domain\Documents\DocumentFacts;
use App\Domain\Fleet\UnitAssignment;
use App\Domain\Fleet\VehicleStatus;
use App\Domain\Inspections\InspectionKind;
use App\Domain\Inspections\Inspections;
use App\Domain\Reservations\AvailabilityService;
use App\Domain\Reservations\ReservationStatus;
use App\Filament\Pages\InspectionWizard;
use App\Filament\Pages\ReservationWorkspace;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/* Owner, Dec 10: when no car of the booked class is free, staff give a similar car of another class. The price stays as booked. */

beforeEach(function () {
    paymentsWorld($this);
    Vehicle::query()->where('vehicle_class_id', $this->mustang->id)->delete();
    $this->mustangCar = Vehicle::factory()->for($this->mustang, 'vehicleClass')->create(['unit_number' => 'Unit 5']);
    $this->camryClass = VehicleClass::firstWhere('slug', 'toyota-camry');
    $this->camry = Vehicle::factory()->for($this->camryClass, 'vehicleClass')->create(['unit_number' => 'Unit 12', 'plate' => 'CAM012']);
    $this->a = managedBooking($this, '2027-06-11 10:00', '2027-06-14 10:00', name: 'Jordan A. Reyes');
    app(UnitAssignment::class)->assign($this->a, $this->mustangCar, manager());
});

function campFree(object $t, VehicleClass $class): int
{
    return app(AvailabilityService::class)->availableUnits($class, LocalTime::toUtc('2027-06-11 10:00'), LocalTime::toUtc('2027-06-14 10:00'));
}

it('gives a similar car when the booked class has none free, keeping the price', function () {
    $this->mustangCar->update(['status' => VehicleStatus::Maintenance]);   // the only Mustang breaks down
    $total = $this->a->fresh()->total_cents;

    app(UnitAssignment::class)->assign($this->a->fresh(), $this->camry, manager());

    $r = $this->a->fresh();
    expect($r->vehicle_id)->toBe($this->camry->id)->and($r->vehicle_class_id)->toBe($this->mustang->id)->and($r->total_cents)->toBe($total)
        ->and(Activity::where('subject_type', Reservation::class)->where('subject_id', $r->id)->latest('id')->first()->description)->toContain('Similar car')->toContain('price unchanged');
});

it('counts the similar car as taken in its own class and frees the booked class', function () {
    $this->mustangCar->update(['status' => VehicleStatus::Maintenance]);
    expect(campFree($this, $this->camryClass))->toBe(1);

    app(UnitAssignment::class)->assign($this->a->fresh(), $this->camry, manager());

    expect(campFree($this, $this->camryClass))->toBe(0);
});

it('keeps the booked class when one of its cars is free', function () {
    expect(fn () => app(UnitAssignment::class)->assign($this->a->fresh(), $this->camry, manager()))
        ->toThrow(ValidationException::class, 'is free then');
});

it('will not give away a similar car that its own class needs', function () {
    $this->mustangCar->update(['status' => VehicleStatus::Maintenance]);
    $camryBooking = Reservation::factory()->create(['vehicle_class_id' => $this->camryClass->id,
        'pickup_at' => LocalTime::toUtc('2027-06-12 10:00'), 'return_at' => LocalTime::toUtc('2027-06-13 10:00')]);

    expect(fn () => app(UnitAssignment::class)->assign($this->a->fresh(), $this->camry, manager()))
        ->toThrow(ValidationException::class, 'needed for');
});

it('offers similar cars at pickup only when the booked class has none ready', function () {
    $inspection = app(Inspections::class)->start(readyForPickup($this->a->fresh()), InspectionKind::Pickup, manager());
    $this->actingAs(manager());
    $page = Livewire\Livewire::test(InspectionWizard::class, ['inspection' => $inspection->id]);
    expect($page->instance()->cars()->pluck('id')->all())->toBe([$this->mustangCar->id]);

    $this->mustangCar->update(['status' => VehicleStatus::Maintenance]);
    $this->a->update(['vehicle_id' => null]);
    expect($page->instance()->cars()->pluck('id')->all())->toContain($this->camry->id);
});

it('names the car actually given on the booking and on the paperwork', function () {
    $this->mustangCar->update(['status' => VehicleStatus::Maintenance]);
    app(UnitAssignment::class)->assign($this->a->fresh(), $this->camry, manager());
    $r = $this->a->fresh();

    expect((new DocumentFacts($r))->car())->toBe('Toyota Camry · FL CAM012');
    $this->actingAs(manager());
    Livewire\Livewire::test(ReservationWorkspace::class, ['number' => $r->number])->set('tab', 'vehicle')
        ->assertSee('given a similar car')->assertSee('Price stays as booked');
});

it('similar means the same kind: a golf car or a boat is never offered for a car, nor the other way round', function () {
    $this->mustangCar->update(['status' => VehicleStatus::Maintenance]);
    $boat = Vehicle::factory()->for(VehicleClass::firstWhere('name', 'Bentley Grand Tourer'), 'vehicleClass')->create(['plate' => 'BOAT01']);
    $golf = Vehicle::factory()->for(VehicleClass::firstWhere('name', 'Titan 6 EV golf car'), 'vehicleClass')->create(['plate' => 'GOLF01']);

    expect(fn () => app(UnitAssignment::class)->assign($this->a->fresh(), $boat, manager()))
        ->toThrow(ValidationException::class, 'is not similar to');
    expect(fn () => app(UnitAssignment::class)->assign($this->a->fresh(), $golf, manager()))
        ->toThrow(ValidationException::class, 'is not similar to');

    $inspection = app(Inspections::class)->start(readyForPickup($this->a->fresh()), InspectionKind::Pickup, manager());
    $this->actingAs(manager());
    $this->a->update(['vehicle_id' => null]);
    $cars = Livewire\Livewire::test(InspectionWizard::class, ['inspection' => $inspection->id])->instance()->cars()->pluck('id')->all();
    expect($cars)->toContain($this->camry->id)->not->toContain($boat->id)->not->toContain($golf->id);
});

it('a golf car booking with its only golf car still out offers nothing else, and says which car is out', function () {
    $golfClass = VehicleClass::firstWhere('name', 'Titan 6 EV golf car');
    $golf = Vehicle::factory()->for($golfClass, 'vehicleClass')->create(['plate' => 'GOLF01', 'status' => VehicleStatus::Rented]);
    Vehicle::factory()->for(VehicleClass::firstWhere('name', 'Bentley Grand Tourer'), 'vehicleClass')->create(['plate' => 'BOAT01']);
    $out = Reservation::factory()->create(['number' => 'DRC-10479', 'vehicle_class_id' => $golfClass->id, 'vehicle_id' => $golf->id, 'status' => ReservationStatus::CheckedOut,
        'pickup_at' => LocalTime::toUtc('2027-06-08 10:00'), 'return_at' => LocalTime::toUtc('2027-06-10 10:00')]);
    $this->travelTo(LocalTime::toUtc('2027-06-10 11:00'));
    $r = Reservation::factory()->create(['number' => 'DRC-10480', 'vehicle_class_id' => $golfClass->id, 'status' => ReservationStatus::Confirmed,
        'pickup_at' => LocalTime::toUtc('2027-06-11 10:00'), 'return_at' => LocalTime::toUtc('2027-06-14 10:00')]);

    $inspection = app(Inspections::class)->start(readyForPickup($r), InspectionKind::Pickup, owner(), 'test');
    $this->actingAs(manager());
    Livewire\Livewire::test(InspectionWizard::class, ['inspection' => $inspection->id])
        ->tap(fn ($page) => expect($page->instance()->cars())->toBeEmpty())
        ->assertSee('No Titan 6 EV golf car is ready yet')
        ->assertSeeText('FL GOLF01 is still out on #'.$out->number.', due back Jun 10, 10:00 AM (late).');
});
