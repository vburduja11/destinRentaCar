<?php

use App\Domain\Delivery\DeliveryFeeCalculator;
use App\Domain\Delivery\Place;
use App\Models\DeliveryZone;
use App\Models\Location;
use Database\Seeders\FleetCatalogSeeder;
use Database\Seeders\ZipCodeSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    seedSettings();
    $this->seed([FleetCatalogSeeder::class, ZipCodeSeeder::class]);
    $this->calc = app(DeliveryFeeCalculator::class);
    $this->near = DeliveryZone::create(['name' => 'Zone 1', 'min_miles' => 0, 'max_miles' => 10, 'delivery_fee_cents' => 2500, 'collection_fee_cents' => 2000]);
    $this->far = DeliveryZone::create(['name' => 'Zone 2', 'min_miles' => 10, 'max_miles' => 25, 'delivery_fee_cents' => 4500, 'collection_fee_cents' => null]);
});

it('charges nothing at the office', function () {
    expect($this->calc->fee(Place::location(Location::firstWhere('code', 'office')), 'delivery')->cents)->toBe(0);
});

it('picks the ring by straight-line miles from the office', function () {
    // 32541 (Destin) is ~8 miles away, 32548 (Fort Walton Beach) ~15 miles.
    expect($this->calc->fee(Place::address('32541'), 'delivery')->cents)->toBe(2500)
        ->and($this->calc->fee(Place::address('32548'), 'delivery')->cents)->toBe(4500)
        ->and($this->calc->fee(Place::address('32541'), 'collection')->cents)->toBe(2000);
});

it('reports a ring with no fee yet as missing, never as free', function () {
    $fee = $this->calc->fee(Place::address('32548'), 'collection');

    expect($fee->cents)->toBeNull()->and($fee->missing)->toBe('Collection fee for Zone 2');
});

it('lets staff force a ZIP into a ring', function () {
    $this->far->zips()->create(['zip' => '32541']);

    expect($this->calc->fee(Place::address('32541'), 'delivery')->cents)->toBe(4500);
});

it('refuses ZIPs outside Florida and outside every ring', function () {
    expect(fn () => $this->calc->fee(Place::address('10001'), 'delivery'))->toThrow(ValidationException::class, 'Florida');
    expect(fn () => $this->calc->fee(Place::address('32301'), 'delivery'))->toThrow(ValidationException::class, 'deliver');
});
