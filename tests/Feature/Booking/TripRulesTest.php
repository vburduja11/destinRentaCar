<?php

use App\Domain\Delivery\Place;
use App\Domain\Reservations\TripRequest;
use App\Domain\Reservations\TripRules;
use App\Models\Addon;
use App\Models\BusinessHour;
use App\Models\Closure;
use App\Models\Location;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo(now()->setDate(2027, 6, 1)->setTime(12, 0));
    $this->camry = VehicleClass::firstWhere('slug', 'toyota-camry');
    $this->office = Place::location(Location::firstWhere('code', 'office'));
});

function tripAt(string $pickup, string $return, array $extra = []): TripRequest
{
    return TripRequest::fromLocal(...$extra + ['class' => test()->camry, 'pickup' => $pickup, 'return' => $return, 'pickupPlace' => test()->office, 'returnPlace' => test()->office]);
}

function tripErrors(TripRequest $trip): array
{
    try {
        app(TripRules::class)->check($trip);

        return [];
    } catch (ValidationException $e) {
        return array_keys($e->errors());
    }
}

it('accepts a normal trip', function () {
    expect(tripErrors(tripAt('2027-06-12 10:00', '2027-06-15 10:00')))->toBe([]);
});

it('refuses a return before the pickup, and a pickup in the past', function () {
    expect(tripErrors(tripAt('2027-06-12 10:00', '2027-06-12 09:00')))->toContain('return_at')
        ->and(tripErrors(tripAt('2027-05-30 10:00', '2027-06-02 10:00')))->toContain('pickup_at');
});

it('keeps the trip inside the rule 17 length', function () {
    setPolicy('trip.min_days', 2);
    setPolicy('trip.max_days', 7);

    expect(tripErrors(tripAt('2027-06-12 10:00', '2027-06-13 10:00')))->toContain('return_at')
        ->and(tripErrors(tripAt('2027-06-12 10:00', '2027-06-20 10:00')))->toContain('return_at')
        ->and(tripErrors(tripAt('2027-06-12 10:00', '2027-06-15 10:00')))->toBe([]);
});

it('only offers the places switched on in rule 15', function () {
    setPolicy('delivery.places', ['office', 'vps']);

    expect(tripErrors(tripAt('2027-06-12 10:00', '2027-06-15 10:00', ['pickupPlace' => Place::location(Location::firstWhere('code', 'ecp'))])))->toContain('pickup_place')
        ->and(tripErrors(tripAt('2027-06-12 10:00', '2027-06-15 10:00', ['returnPlace' => Place::address('32541', '1 Sample Way')])))->toContain('return_place');
});

it('is open any time while no business hours are set ("Call anytime")', function () {
    expect(tripErrors(tripAt('2027-06-12 03:00', '2027-06-15 23:30')))->toBe([]);
});

it('keeps pickups inside business hours and closures, and follows rule 16 for returns', function () {
    foreach (range(0, 6) as $day) {
        BusinessHour::create(['weekday' => $day, 'opens_at' => '08:00', 'closes_at' => '18:00']);
    }
    Closure::create(['date' => '2027-07-04', 'reason' => 'Independence Day']);
    setPolicy('trip.after_hours_returns', 'not_allowed');

    expect(tripErrors(tripAt('2027-06-12 07:00', '2027-06-15 10:00')))->toContain('pickup_at')
        ->and(tripErrors(tripAt('2027-07-04 10:00', '2027-07-06 10:00')))->toContain('pickup_at')
        ->and(tripErrors(tripAt('2027-06-12 10:00', '2027-06-15 21:00')))->toContain('return_at');

    setPolicy('trip.after_hours_returns', 'allowed');
    expect(tripErrors(tripAt('2027-06-12 10:00', '2027-06-15 21:00')))->toBe([]);
});

it('limits extra drivers to rule 20 and extras to their most per booking', function () {
    setPolicy('drivers.max_additional_drivers', 1);
    $cooler = Addon::firstWhere('slug', 'cooler');
    $cooler->update(['max_per_reservation' => 2]);

    expect(tripErrors(tripAt('2027-06-12 10:00', '2027-06-15 10:00', ['additionalDrivers' => 2])))->toContain('additional_drivers')
        ->and(tripErrors(tripAt('2027-06-12 10:00', '2027-06-15 10:00', ['addons' => [$cooler->id => 3]])))->toContain('addons');
});

it('asks for the rule 15 notice before a delivery', function () {
    setPolicy('delivery.notice_hours', 24);

    expect(tripErrors(tripAt('2027-06-02 06:00', '2027-06-05 10:00', ['pickupPlace' => Place::location(Location::firstWhere('code', 'vps'))])))->toContain('pickup_at')
        ->and(tripErrors(tripAt('2027-06-02 10:00', '2027-06-05 10:00')))->toBe([]);
});
