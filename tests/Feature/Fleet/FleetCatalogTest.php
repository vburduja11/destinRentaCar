<?php

use App\Domain\Delivery\LocationFeeType;
use App\Domain\Fleet\VehicleCategory;
use App\Domain\Settings\Policy;
use App\Models\Addon;
use App\Models\Location;
use App\Models\Setting;
use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;

/*
 * Real values only: the ten products on destinrentacar.com (Dec 9), including the pontoon boat,
 * at the hub rates per day. Anything not given (deposits, weekly rates, extra prices) stays empty.
 */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
});

it('seeds the ten destinrentacar.com products at their rates per day, in cents', function () {
    expect(VehicleClass::orderBy('sort')->pluck('daily_rate_cents', 'name')->all())->toBe([
        'Toyota Camry' => 7900,
        'Ford Mustang' => 8900,
        'Chrysler Pacifica' => 8900,
        'Ford Expedition Max' => 9900,
        'Jeep Wrangler' => 9900,
        'Ford Transit Cargo' => 9900,
        'Ford Transit Passenger XL' => 12900,
        'Titan 6 EV golf car' => 13900,
        'Mercedes-Benz C-Class' => 14900,
        'Bentley Grand Tourer' => 49900,
    ]);
});

it('takes seats, doors and fuel from the live site, and leaves out doors on the golf car and the boat', function () {
    expect(VehicleClass::orderBy('sort')->get()->mapWithKeys(fn ($c) => [$c->slug => [$c->seats, $c->doors, $c->fuel_type]])->all())->toBe([
        'toyota-camry' => [4, 5, 'Gas'],
        'ford-mustang' => [4, 3, 'Gas'],
        'chrysler-pacifica' => [7, 5, 'Gas'],
        'ford-expedition-max' => [5, 5, 'Gas'],
        'jeep-wrangler' => [4, 5, 'Gas'],
        'ford-transit-cargo' => [3, 4, 'Gas'],
        'ford-transit-passenger-xl' => [12, 5, 'Gas'],
        'titan-6-ev-golf-car' => [6, null, 'Electric'],
        'mercedes-benz-c-class' => [5, 5, 'Gas'],
        'bentley-grand-tourer' => [11, null, 'Gas'],
    ]);
});

it('copies the site descriptions, except the three that describe the wrong vehicle', function () {
    expect(VehicleClass::firstWhere('slug', 'toyota-camry')->description)->toStartWith('The Toyota Camry is a reliable and stylish midsize sedan')
        ->and(VehicleClass::whereNull('description')->orderBy('sort')->pluck('slug')->all())
        ->toBe(['jeep-wrangler', 'titan-6-ev-golf-car', 'bentley-grand-tourer']);
});

it('invents nothing the owner has not given', function () {
    expect(VehicleClass::whereNotNull('deposit_cents')->count())->toBe(0)
        ->and(VehicleClass::whereNotNull('weekly_rate_cents')->count())->toBe(0)
        ->and(Addon::whereNotNull('price_cents')->count())->toBe(0);
});

it('puts each product in a fleet category and shows "or Similar" except the golf car', function () {
    $camry = VehicleClass::firstWhere('slug', 'toyota-camry');
    $golf = VehicleClass::firstWhere('slug', 'titan-6-ev-golf-car');
    $boat = VehicleClass::firstWhere('slug', 'bentley-grand-tourer');

    expect($camry->category)->toBe(VehicleCategory::Sedan)
        ->and($camry->displayName())->toBe('Toyota Camry or Similar')
        ->and($golf->category)->toBe(VehicleCategory::GolfCar)
        ->and($golf->displayName())->toBe('Titan 6 EV golf car')
        ->and($boat->category)->toBe(VehicleCategory::PontoonBoat)
        ->and($boat->displayName())->toBe('Bentley Grand Tourer or Similar')
        ->and(VehicleCategory::PontoonBoat->label())->toBe('Pontoon boats');
});

it('has a WebP photo for every product', function () {
    $classes = VehicleClass::all();

    expect($classes->whereNull('image_path'))->toHaveCount(0);
    $classes->each(function (VehicleClass $class) {
        expect($class->image_path)->toEndWith('.webp')
            ->and(file_exists(public_path($class->image_path)))->toBeTrue();
    });
});

it('seeds the office and the three airports, and no hotels', function () {
    expect(Location::orderBy('sort')->pluck('code')->all())->toBe(['office', 'vps', 'ecp', 'dts'])
        ->and(Location::where('type', 'hotel')->count())->toBe(0)
        ->and(Location::firstWhere('code', 'office')->only(['address_line1', 'city', 'zip']))
        ->toBe(['address_line1' => '80 Seascape Dr', 'city' => 'Miramar Beach', 'zip' => '32550'])
        ->and(Location::firstWhere('code', 'office')->fee_type)->toBe(LocationFeeType::Free)
        ->and(Location::firstWhere('code', 'office')->deliveryFeeCents())->toBe(0);
});

it('takes the airport fee from rule 15 until a place has its own', function () {
    $vps = Location::firstWhere('code', 'vps');

    expect($vps->deliveryFeeCents())->toBeNull();
});

it('uses the rule 15 airport fee once it is set', function () {
    Setting::where('key', 'delivery.airport_fee_cents')->update(['value' => json_encode(2500)]);
    app(Policy::class)->flush();

    expect(Location::firstWhere('code', 'ecp')->deliveryFeeCents())->toBe(2500);
});

it('seeds the four Figma extras with no prices and counted units', function () {
    expect(Addon::orderBy('sort')->pluck('name')->all())->toBe(['Child seat', 'Beach chairs', 'Cooler', 'Umbrella'])
        ->and(Addon::where('tracks_units', false)->count())->toBe(0);
});

it('can run twice without duplicating anything', function () {
    $this->seed(FleetCatalogSeeder::class);

    expect(VehicleClass::count())->toBe(10)
        ->and(Location::count())->toBe(4)
        ->and(Addon::count())->toBe(4);
});

it('never overwrites a value staff have changed', function () {
    VehicleClass::firstWhere('slug', 'toyota-camry')->update(['daily_rate_cents' => 8100]);
    $this->seed(FleetCatalogSeeder::class);

    expect(VehicleClass::firstWhere('slug', 'toyota-camry')->daily_rate_cents)->toBe(8100);
});
