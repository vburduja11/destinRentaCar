<?php

use App\Domain\Fleet\UnitAssignment;
use App\Domain\Fleet\VehicleStatus;
use App\Filament\Pages\ReservationWorkspace;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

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
    expect(fn () => $assign->assign($this->b, $camry, manager()))->toThrow(ValidationException::class, 'is free then');

    $this->units[1]->update(['status' => VehicleStatus::Maintenance]);
    expect(fn () => $assign->assign($this->b, $this->units[1], manager()))->toThrow(ValidationException::class, 'maintenance');
});

// Owner, Dec 10: assign a car right on the booking's Vehicle tab, when it is not booked elsewhere for those dates.
it('lists only the cars free for the booking\'s dates on the Vehicle tab, and assigns one', function () {
    app(UnitAssignment::class)->assign($this->a, $this->units[0], manager());
    Vehicle::factory()->for($this->mustang, 'vehicleClass')->create(['status' => VehicleStatus::Maintenance]);

    expect(app(UnitAssignment::class)->freeCars($this->b)->pluck('id')->all())->toBe([$this->units[1]->id]);

    $this->actingAs(manager());
    Livewire::test(ReservationWorkspace::class, ['number' => $this->b->number])
        ->set('tab', 'vehicle')
        ->assertSee('Assign a car')->assertSee($this->units[1]->fresh()->label())
        ->set('assignVehicleId', $this->units[0]->id)->call('assignVehicle')
        ->assertNotified()
        ->set('assignVehicleId', $this->units[1]->id)->call('assignVehicle');

    expect($this->b->fresh()->vehicle_id)->toBe($this->units[1]->id);
});
