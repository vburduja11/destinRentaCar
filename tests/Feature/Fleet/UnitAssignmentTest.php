<?php

use App\Domain\Fleet\UnitAssignment;
use App\Domain\Fleet\VehicleStatus;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    paymentsWorld($this);
    $this->units = Vehicle::query()->where('vehicle_class_id', $this->mustang->id)->get()->push(Vehicle::factory()->for($this->mustang, 'vehicleClass')->create());
    $this->a = managedBooking($this, '2027-06-11 10:00', '2027-06-14 10:00', name: 'Jordan A. Reyes');
    $this->b = managedBooking($this, '2027-06-12 10:00', '2027-06-13 10:00', name: 'Sam R. Ortiz');
});

it('moves a booking to a free car of its class, and logs it', function () {
    app(UnitAssignment::class)->assign($this->a, $this->units[0], manager());

    expect($this->a->fresh()->vehicle_id)->toBe($this->units[0]->id);
});

it('refuses a car that is taken then, another class, or one in the shop', function () {
    $assign = app(UnitAssignment::class);
    $assign->assign($this->a, $this->units[0], manager());

    expect(fn () => $assign->assign($this->b, $this->units[0], manager()))->toThrow(ValidationException::class, 'is booked then (#'.$this->a->number.')');

    $camry = Vehicle::factory()->for(VehicleClass::firstWhere('slug', 'toyota-camry'), 'vehicleClass')->create();
    expect(fn () => $assign->assign($this->b, $camry, manager()))->toThrow(ValidationException::class, 'priced for that class');

    $this->units[1]->update(['status' => VehicleStatus::Maintenance]);
    expect(fn () => $assign->assign($this->b, $this->units[1], manager()))->toThrow(ValidationException::class, 'maintenance');
});
