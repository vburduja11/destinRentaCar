<?php

use App\Domain\Delivery\Place;
use App\Domain\Pricing\PriceQuote;
use App\Domain\Reservations\TripRequest;
use App\Models\Addon;
use App\Models\Location;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;

/*
 * Spec sample trip (placeholder prices, tests only): 3 days × $112 + child seat $18 + surcharge $6
 * + 7.5% tax = $387.00.
 */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->minivan = VehicleClass::factory()->create(['name' => 'Sample minivan', 'daily_rate_cents' => 11200]);
    $this->seat = Addon::firstWhere('slug', 'child-seat');
    $this->seat->update(['price_cents' => 600]);
    $this->office = Place::location(Location::firstWhere('code', 'office'));
    setPolicy('booking.addon_pricing', 'per_day');
    setPolicy('money.sales_tax_bps', 750);
});

function sampleTrip(array $overrides = []): TripRequest
{
    $t = test();

    return TripRequest::fromLocal(...$overrides + [
        'class' => $t->minivan,
        'pickup' => '2027-06-12 10:00',
        'return' => '2027-06-15 10:00',
        'pickupPlace' => $t->office,
        'returnPlace' => $t->office,
        'addons' => [$t->seat->id => 1],
    ]);
}

it('prices the spec sample trip at exactly $387.00', function () {
    $quote = app(PriceQuote::class)->for(sampleTrip());

    expect($quote->days)->toBe(3)
        ->and($quote->isComplete())->toBeTrue()
        ->and(collect($quote->lines)->map(fn ($l) => [$l->kind, $l->amountCents])->all())->toBe([
            ['rental', 33600],
            ['addon', 1800],
            ['surcharge', 600],
            ['tax', 2700],
        ])
        ->and($quote->subtotalCents)->toBe(36000)
        ->and($quote->taxCents)->toBe(2700)
        ->and($quote->totalCents)->toBe(38700);
});

it('counts every started 24 hours as a day, with one day at least', function (string $pickup, string $return, int $days) {
    expect(app(PriceQuote::class)->for(sampleTrip(['pickup' => $pickup, 'return' => $return, 'addons' => []]))->days)->toBe($days);
})->with([
    'exactly a day' => ['2027-06-12 10:00', '2027-06-13 10:00', 1],
    'a day and a minute' => ['2027-06-12 10:00', '2027-06-13 10:01', 2],
    'a few hours' => ['2027-06-12 10:00', '2027-06-12 14:00', 1],
    'across the DST change' => ['2027-03-13 10:00', '2027-03-14 10:00', 1],
]);

it('prices extras the rule 14 way', function (string $model, ?int $cap, int $expected) {
    setPolicy('booking.addon_pricing', $model);
    $this->seat->update(['price_cents' => 600, 'max_charge_cents' => $cap]);

    $line = collect(app(PriceQuote::class)->for(sampleTrip(['addons' => [$this->seat->id => 2]]))->lines)->firstWhere('kind', 'addon');

    expect($line->amountCents)->toBe($expected);
})->with([
    'per day' => ['per_day', null, 3600],
    'per trip' => ['per_trip', null, 1200],
    'per day, capped per trip' => ['per_day_capped', 1000, 2000],
    'per day, under the cap' => ['per_day_capped', 5000, 3600],
]);

it('uses the weekly rate for whole weeks when the class has one', function () {
    $this->minivan->update(['weekly_rate_cents' => 70000]);

    $rental = collect(app(PriceQuote::class)->for(sampleTrip(['return' => '2027-06-21 10:00', 'addons' => []]))->lines)->firstWhere('kind', 'rental');

    expect($rental->amountCents)->toBe(70000 + 2 * 11200);
});

it('adds the young-driver fee, extra drivers and the recovery fee from rules 2, 20 and 27', function () {
    setPolicy('drivers.under_25_rule', 'surcharge');
    setPolicy('drivers.under_25_fee_cents', 2500);
    setPolicy('drivers.additional_driver_fee_cents', 1000);
    setPolicy('drivers.additional_driver_fee_per', 'trip');
    setPolicy('drivers.max_additional_drivers', 2);
    setPolicy('money.vehicle_license_fee_cents', 150);
    setPolicy('money.vehicle_license_fee_per', 'day');

    $lines = collect(app(PriceQuote::class)->for(sampleTrip(['addons' => [], 'under25' => true, 'additionalDrivers' => 2]))->lines)
        ->mapWithKeys(fn ($l) => [$l->kind => $l->amountCents]);

    expect($lines->only(['underage', 'additional_driver', 'license_fee'])->all())
        ->toBe(['underage' => 7500, 'additional_driver' => 2000, 'license_fee' => 450]);
});

it('never guesses a missing price: the quote lists what is missing and cannot be sold', function () {
    $this->seat->update(['price_cents' => null]);
    setPolicy('money.sales_tax_bps', null);

    $quote = app(PriceQuote::class)->for(sampleTrip());

    expect($quote->isComplete())->toBeFalse()
        ->and($quote->missing)->toBe(['Child seat price', 'Sales tax (rule 27)']);
});

it('adds the airport fee from rule 15 for an airport pickup', function () {
    setPolicy('delivery.airport_fee_cents', 3500);

    $quote = app(PriceQuote::class)->for(sampleTrip([
        'pickupPlace' => Place::location(Location::firstWhere('code', 'vps')), 'addons' => [],
    ]));

    expect(collect($quote->lines)->firstWhere('kind', 'delivery')->amountCents)->toBe(3500)
        ->and(collect($quote->lines)->firstWhere('kind', 'collection'))->toBeNull();
});

it('leaves extras that are not taxable out of the tax', function () {
    $this->seat->update(['taxable' => false]);

    $quote = app(PriceQuote::class)->for(sampleTrip());

    expect($quote->taxCents)->toBe((int) round((33600 + 600) * 0.075));
});
