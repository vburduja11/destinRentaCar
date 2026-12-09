<?php

use App\Domain\Delivery\Place;
use App\Domain\Reservations\HoldManager;
use App\Domain\Reservations\TripRequest;
use App\Models\Location;
use App\Models\ReservationHold;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo(LocalTime::toUtc('2027-06-01 12:00'));
    setPolicy('money.sales_tax_bps', 750);
    $this->pacifica = VehicleClass::firstWhere('slug', 'chrysler-pacifica');
    Vehicle::factory()->for($this->pacifica, 'vehicleClass')->create();
    $office = Place::location(Location::firstWhere('code', 'office'));
    $this->trip = TripRequest::fromLocal($this->pacifica, '2027-06-12 10:00', '2027-06-15 10:00', $office, $office);
    $this->holds = app(HoldManager::class);
});

it('holds the car for the rule length with the quoted total', function () {
    setPolicy('booking.hold_minutes', 15);

    $hold = $this->holds->place($this->trip, 'session-a');

    expect($hold->expires_at->equalTo(now()->addMinutes(15)))->toBeTrue()
        ->and($hold->total_cents)->toBe((int) round((3 * 8900 + 3 * 200) * 1.075))
        ->and($hold->token)->toHaveLength(36)
        ->and($hold->isActive())->toBeTrue();
});

it('refuses a second hold on the last car', function () {
    $this->holds->place($this->trip, 'session-a');

    expect(fn () => $this->holds->place($this->trip, 'session-b'))->toThrow(ValidationException::class, 'just been taken');
});

it('frees the car once the hold expires, and the release job marks it', function () {
    $hold = $this->holds->place($this->trip, 'session-a');
    $this->travel(16)->minutes();

    expect($hold->fresh()->isActive())->toBeFalse();
    $this->artisan('holds:release-expired')->expectsOutputToContain('1 checkout hold released')->assertSuccessful();
    expect($hold->fresh()->released_at)->not->toBeNull()
        ->and($this->holds->place($this->trip, 'session-b'))->toBeInstanceOf(ReservationHold::class);
});

it('lets the same checkout change its own hold without fighting itself', function () {
    $hold = $this->holds->place($this->trip, 'session-a');
    $office = Place::location(Location::firstWhere('code', 'office'));
    $longer = TripRequest::fromLocal($this->pacifica, '2027-06-12 10:00', '2027-06-16 10:00', $office, $office);

    $new = $this->holds->replace($hold, $longer);

    expect($hold->fresh()->released_at)->not->toBeNull()
        ->and($new->isActive())->toBeTrue()
        ->and($new->return_at->equalTo(LocalTime::toUtc('2027-06-16 10:00')))->toBeTrue();
});

it('will not hold a trip whose price is not complete', function () {
    setPolicy('money.sales_tax_bps', null);

    expect(fn () => $this->holds->place($this->trip, 'session-a'))->toThrow(ValidationException::class, 'online yet');
});

it('runs the release job every minute', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($e) => str_contains($e->command ?? '', 'holds:release-expired'));

    expect($events)->toHaveCount(1)->and($events->first()->expression)->toBe('* * * * *');
});
