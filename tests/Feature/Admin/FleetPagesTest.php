<?php

use App\Domain\Fleet\VehicleMoney;
use App\Domain\Fleet\VehicleStatus;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Filament\Resources\Vehicles\Pages\CreateVehicle;
use App\Filament\Resources\Vehicles\Pages\ListVehicles;
use App\Filament\Resources\Vehicles\Pages\ViewVehicle;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;
use Livewire\Livewire;

/* Figma A09 Fleet and A09b Vehicle detail. */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->mustang = VehicleClass::firstWhere('slug', 'ford-mustang');
    $this->expedition = VehicleClass::firstWhere('slug', 'ford-expedition-max');
});

it('shows the fleet as cards with the summary line and the Figma chips', function () {
    Vehicle::factory()->for($this->mustang, 'vehicleClass')->create(['unit_number' => 'Unit 3', 'plate' => 'MUS003']);
    Vehicle::factory()->for($this->expedition, 'vehicleClass')->create(['unit_number' => 'Unit 7', 'status' => VehicleStatus::Rented]);

    $this->actingAs(manager())->get('/admin/vehicles')->assertOk()
        ->assertSeeInOrder(['Fleet', '2 cars · 1 out now · 1 ready · 0 in maintenance'])
        ->assertSeeInOrder(['All classes', 'SUVs', 'Minivans', 'Sport cars', 'Sedans', 'Passenger vans', 'Golf cars'])
        ->assertSeeInOrder(['Any status', 'Ready', 'Out', 'Maintenance'])
        ->assertSee('Ford Mustang')->assertSee('FL MUS003')->assertDontSee('Unit 3')
        ->assertSee('images/makes/ford.svg', false)
        ->assertSee('Vehicle classes')->assertSee('Add car');
});

it('filters cards by class chip and status chip', function () {
    $this->actingAs(manager());
    Vehicle::factory()->for($this->mustang, 'vehicleClass')->create(['unit_number' => 'Unit 3', 'plate' => 'MUS003']);
    Vehicle::factory()->for($this->expedition, 'vehicleClass')->create(['unit_number' => 'Unit 7', 'plate' => 'EXP007', 'status' => VehicleStatus::Rented]);

    Livewire::test(ListVehicles::class)
        ->call('filterCategory', 'suv')->assertSee('FL EXP007')->assertDontSee('FL MUS003')
        ->call('filterCategory', null)->call('filterStatus', 'available')->assertSee('FL MUS003')->assertDontSee('FL EXP007');
});

it('lets counter staff look but not add or change cars', function () {
    $car = Vehicle::factory()->for($this->mustang, 'vehicleClass')->create();
    $this->actingAs(counterStaff());

    $this->get('/admin/vehicles')->assertOk()->assertDontSee('Add car');
    $this->get("/admin/vehicles/{$car->id}")->assertOk()->assertDontSee('Add cost');
    $this->get('/admin/vehicles/create')->assertForbidden();
    $this->get("/admin/vehicles/{$car->id}/edit")->assertForbidden();
});

it('adds a car through the Filament form', function () {
    $this->actingAs(manager());

    Livewire::test(CreateVehicle::class)
        ->fillForm(['vehicle_class_id' => $this->mustang->id, 'unit_number' => 'Unit 30', 'plate' => 'SAMPLE30', 'status' => 'available', 'odometer' => 100])
        ->call('create')->assertHasNoFormErrors();

    expect(Vehicle::firstWhere('unit_number', 'Unit 30')->vehicleClass->is($this->mustang))->toBeTrue();
});

it('refuses a unit number that is already used', function () {
    Vehicle::factory()->create(['unit_number' => 'Unit 30']);
    $this->actingAs(manager());

    Livewire::test(CreateVehicle::class)
        ->fillForm(['vehicle_class_id' => $this->mustang->id, 'unit_number' => 'Unit 30', 'status' => 'available'])
        ->call('create')->assertHasFormErrors(['unit_number' => 'unique']);
});

it('shows the vehicle detail like Figma A09b', function () {
    $this->travelTo(LocalTime::toUtc('2027-06-15 12:00')); // a cost dated "today" must fall in this month in Central Time
    $car = Vehicle::factory()->for($this->mustang, 'vehicleClass')->create([
        'unit_number' => 'Unit 3', 'plate' => 'SAMPLE3', 'odometer' => 12480, 'fuel_type' => 'Gas', 'seats' => 4,
    ]);
    $car->costs()->create(['type' => 'service', 'amount_cents' => 8900, 'incurred_on' => now()]);

    $this->actingAs(manager())->get("/admin/vehicles/{$car->id}")->assertOk()
        ->assertSee('Ford Mustang · FL SAMPLE3')
        ->assertSee('Sport cars · 4 seats · Gas · Plate FL SAMPLE3 · 12,480 miles')
        ->assertSeeInOrder(['Money from this car', 'Earned', '$0', 'Costs', '$89', 'Net', '−$89', 'Days rented', 'Utilisation'])
        ->assertSeeInOrder(['Bookings', 'Costs', 'Blocks', 'Photos', 'Inspections', 'Damage history'])
        ->assertSee('Block dates')->assertSee('Add cost')->assertSee('Edit car');
});

it('earns from the bookings the car was rented on: money paid this year, days and utilisation', function () {
    $this->travelTo(LocalTime::toUtc('2027-01-10 12:00'));
    $car = Vehicle::factory()->for($this->mustang, 'vehicleClass')->create(['plate' => 'SAMPLE3']);
    $car->costs()->create(['type' => 'service', 'amount_cents' => 8900, 'incurred_on' => now()]);
    $trip = Reservation::factory()->create(['vehicle_class_id' => $this->mustang->id, 'vehicle_id' => $car->id, 'status' => ReservationStatus::Returned,
        'pickup_at' => LocalTime::toUtc('2027-01-03 10:00'), 'return_at' => LocalTime::toUtc('2027-01-08 10:00'), 'days' => 5]);
    Payment::create(['reservation_id' => $trip->id, 'customer_id' => $trip->customer_id, 'purpose' => 'booking', 'method' => 'card', 'status' => PaymentStatus::Succeeded,
        'amount_cents' => 50000, 'idempotency_key' => 'k1', 'paid_at' => LocalTime::toUtc('2027-01-02 09:00')]);
    Reservation::factory()->create(['vehicle_class_id' => $this->mustang->id, 'vehicle_id' => $car->id, 'status' => ReservationStatus::Cancelled,
        'pickup_at' => LocalTime::toUtc('2027-01-04 10:00'), 'return_at' => LocalTime::toUtc('2027-01-05 10:00'), 'days' => 1]);

    expect(app(VehicleMoney::class)->forYear($car))->toMatchArray(['earned' => 50000, 'costs' => 8900, 'net' => 41100, 'days' => 5, 'utilisation' => 50]);
});

it('adds a cost in dollars and stores cents with the staff member', function () {
    $car = Vehicle::factory()->create();
    $this->actingAs($user = manager());

    Livewire::test(ViewVehicle::class, ['record' => $car->id])
        ->callAction('addCost', ['type' => 'tires', 'amount' => '412.50', 'incurred_on' => '2027-06-01', 'vendor' => 'Sample Tire Co'])
        ->assertHasNoActionErrors();

    expect($car->costs()->first()->only(['amount_cents', 'created_by']))->toBe(['amount_cents' => 41250, 'created_by' => $user->id]);
});

it('blocks dates in Central Time and stores UTC', function () {
    $car = Vehicle::factory()->create();
    $this->actingAs(manager());

    Livewire::test(ViewVehicle::class, ['record' => $car->id])
        ->callAction('blockDates', ['starts_at' => '2027-06-12 09:00', 'ends_at' => '2027-06-12 17:00', 'reason' => 'Oil change'])
        ->assertHasNoActionErrors();

    expect($car->blocks()->first()->starts_at->format('Y-m-d H:i'))->toBe('2027-06-12 14:00');
});

it('refuses a block that ends before it starts', function () {
    $car = Vehicle::factory()->create();
    $this->actingAs(manager());

    Livewire::test(ViewVehicle::class, ['record' => $car->id])
        ->callAction('blockDates', ['starts_at' => '2027-06-12 09:00', 'ends_at' => '2027-06-11 17:00', 'reason' => 'Oil change'])
        ->assertHasActionErrors(['ends_at']);
});
