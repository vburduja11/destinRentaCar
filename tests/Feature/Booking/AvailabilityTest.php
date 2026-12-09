<?php

use App\Domain\Delivery\Place;
use App\Domain\Fleet\VehicleStatus;
use App\Domain\Reservations\AvailabilityService;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Reservations\TripRequest;
use App\Models\Addon;
use App\Models\Location;
use App\Models\Reservation;
use App\Models\ReservationHold;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo(LocalTime::toUtc('2027-06-01 12:00'));
    $this->pacifica = VehicleClass::firstWhere('slug', 'chrysler-pacifica');
    $this->cars = Vehicle::factory()->count(2)->for($this->pacifica, 'vehicleClass')->create();
    $this->svc = app(AvailabilityService::class);
    setPolicy('trip.turnaround_minutes', 120);
});

function booked(VehicleClass $class, string $from, string $to, ReservationStatus $status = ReservationStatus::Confirmed): Reservation
{
    return Reservation::factory()->create([
        'vehicle_class_id' => $class->id, 'status' => $status,
        'pickup_at' => LocalTime::toUtc($from), 'return_at' => LocalTime::toUtc($to),
    ]);
}

function free(string $from, string $to): int
{
    return test()->svc->availableUnits(test()->pacifica, LocalTime::toUtc($from), LocalTime::toUtc($to));
}

it('counts every active car in the class', function () {
    Vehicle::factory()->for($this->pacifica, 'vehicleClass')->create(['status' => VehicleStatus::Retired]);

    expect(free('2027-06-12 10:00', '2027-06-15 10:00'))->toBe(2);
});

it('takes off bookings that overlap, and ignores cancelled ones', function () {
    booked($this->pacifica, '2027-06-13 10:00', '2027-06-14 10:00');
    booked($this->pacifica, '2027-06-12 10:00', '2027-06-20 10:00', ReservationStatus::Cancelled);

    expect(free('2027-06-12 10:00', '2027-06-15 10:00'))->toBe(1)
        ->and(free('2027-06-16 10:00', '2027-06-18 10:00'))->toBe(2);
});

it('uses the busiest moment, not the number of bookings', function () {
    // Two short trips one after the other use only one car.
    booked($this->pacifica, '2027-06-12 10:00', '2027-06-13 08:00');
    booked($this->pacifica, '2027-06-14 10:00', '2027-06-15 08:00');

    expect(free('2027-06-12 10:00', '2027-06-15 10:00'))->toBe(1);
});

it('keeps the rule 18 turnaround buffer after every return', function () {
    booked($this->pacifica, '2027-06-10 10:00', '2027-06-12 09:00');
    booked($this->pacifica, '2027-06-10 10:00', '2027-06-12 09:00');

    expect(free('2027-06-12 10:00', '2027-06-14 10:00'))->toBe(0)
        ->and(free('2027-06-12 11:00', '2027-06-14 10:00'))->toBe(2);
});

it('leaves room before the next pickup for the buffer after this trip', function () {
    booked($this->pacifica, '2027-06-15 11:00', '2027-06-17 10:00');
    booked($this->pacifica, '2027-06-15 11:00', '2027-06-17 10:00');

    expect(free('2027-06-12 10:00', '2027-06-15 10:00'))->toBe(0)
        ->and(free('2027-06-12 10:00', '2027-06-15 09:00'))->toBe(2);
});

it('takes off blocked dates and live checkout holds, but not expired holds', function () {
    $this->cars[0]->blocks()->create(['reason' => 'Oil change', 'starts_at' => LocalTime::toUtc('2027-06-13 09:00'), 'ends_at' => LocalTime::toUtc('2027-06-13 17:00')]);
    ReservationHold::factory()->for($this->pacifica, 'vehicleClass')->create([
        'pickup_at' => LocalTime::toUtc('2027-06-12 10:00'), 'return_at' => LocalTime::toUtc('2027-06-15 10:00'), 'expires_at' => now()->addMinutes(10),
    ]);
    ReservationHold::factory()->for($this->pacifica, 'vehicleClass')->create([
        'pickup_at' => LocalTime::toUtc('2027-06-12 10:00'), 'return_at' => LocalTime::toUtc('2027-06-15 10:00'), 'expires_at' => now()->subMinute(),
    ]);

    expect(free('2027-06-12 10:00', '2027-06-15 10:00'))->toBe(0)
        ->and(free('2027-06-14 10:00', '2027-06-15 10:00'))->toBe(1);
});

it('counts extra units the same way', function () {
    $seat = Addon::firstWhere('slug', 'child-seat');
    $seat->units()->createMany([['label' => 'Seat #1', 'status' => 'available'], ['label' => 'Seat #2', 'status' => 'available'], ['label' => 'Seat #3', 'status' => 'retired']]);
    booked($this->pacifica, '2027-06-12 10:00', '2027-06-14 10:00')->addons()->create(['addon_id' => $seat->id, 'quantity' => 1]);

    expect($this->svc->availableAddonUnits($seat, LocalTime::toUtc('2027-06-12 10:00'), LocalTime::toUtc('2027-06-15 10:00')))->toBe(1)
        ->and($this->svc->availableAddonUnits(Addon::firstWhere('slug', 'cooler')->fill(['tracks_units' => false]), now(), now()->addDay()))->toBeNull();
});

it('says whether a whole trip fits, extras included', function () {
    $seat = Addon::firstWhere('slug', 'child-seat');
    $seat->units()->create(['label' => 'Seat #1', 'status' => 'available']);
    $trip = fn (int $seats) => TripRequest::fromLocal($this->pacifica, '2027-06-12 10:00', '2027-06-15 10:00',
        Place::location(Location::firstWhere('code', 'office')), Place::location(Location::firstWhere('code', 'office')), addons: [$seat->id => $seats]);

    expect($this->svc->fits($trip(1)))->toBeTrue()
        ->and($this->svc->fits($trip(2)))->toBeFalse();
});
