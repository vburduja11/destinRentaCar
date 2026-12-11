<?php

use App\Domain\Fleet\VehicleStatus;
use App\Domain\Settings\Policy;
use App\Domain\Site\Seo\LandingPages;
use App\Models\Location;
use App\Models\Setting;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\AirportHandoffSampleSeeder;
use Database\Seeders\FleetCatalogSeeder;
use Database\Seeders\SamplePricesSeeder;
use Database\Seeders\ZipCodeSeeder;

/* SEO part 3: car type and place pages written from the settings, each with a quotable quick answer. */

beforeEach(function () {
    seedSettings();
    (new FleetCatalogSeeder)->run();
    (new ZipCodeSeeder)->run();
    (new SamplePricesSeeder)->run();
    (new AirportHandoffSampleSeeder)->run();
});

/** Words a person reads in <main>. */
function mainWords(string $html): int
{
    preg_match('#<main\b.*?</main>#s', $html, $m);
    $text = strip_tags(str_replace('<', ' <', preg_replace('#<(script|style|svg)\b.*?</\1>#s', '', $m[0])));

    return str_word_count(html_entity_decode($text));
}

function quickAnswer(string $html): string
{
    preg_match('#data-quick-answer[^>]*>(.*?)</(section|div|aside)>#s', $html, $m);

    return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[1] ?? ''))));
}

it('has a simple page for each car type: one "from" price, the cars, and a way to book', function (string $slug, string $car) {
    VehicleClass::all()->each(fn (VehicleClass $c) => Vehicle::factory()->for($c)->create());
    $html = $this->get("/cars/{$slug}")->assertOk()->getContent();
    $class = VehicleClass::firstWhere('name', $car);
    $from = '$'.number_format($class->daily_rate_cents / 100);
    preg_match('#<main\b.*?</main>#s', $html, $main);
    preg_match_all('/\$[\d,]+(\.\d\d)?/', html_entity_decode(strip_tags($main[0])), $prices);

    expect(mainWords($html))->toBeLessThanOrEqual(800)
        ->and(array_values(array_unique($prices[0])))->toBe([$from]) // only the "from" price, no fee lists
        ->and($html)->toContain('data-from-price')
        ->and(quickAnswer($html))->toContain($from)->toContain('80 Seascape Dr, Miramar Beach')->toContain('book')
        ->and($html)->toContain('href="'.route('book'))->toContain('Last updated');
})->with([
    ['suv-rental', 'Ford Expedition Max'],
    ['minivan-rental', 'Chrysler Pacifica'],
    ['convertible-sports-car-rental', 'Ford Mustang'],
    ['luxury-car-rental', 'Mercedes-Benz C-Class'],
    ['passenger-van-rental', 'Ford Transit Passenger XL'],
    ['cargo-van-rental', 'Ford Transit Cargo'],
    ['golf-cart-rental', 'Titan 6 EV golf car'],
    ['sedan-rental', 'Toyota Camry'],
]);

it('works out the "from" price from the cars in stock', function () {
    $jeep = VehicleClass::firstWhere('name', 'Jeep Wrangler');
    $jeep->update(['daily_rate_cents' => 8000]);
    $expedition = VehicleClass::firstWhere('name', 'Ford Expedition Max');
    Vehicle::factory()->for($expedition)->create();
    $jeepCar = Vehicle::factory()->for($jeep)->create(['status' => VehicleStatus::Retired]);

    expect(quickAnswer($this->get('/cars/suv-rental')->getContent()))->toContain('$99')->not->toContain('$80');

    $jeepCar->update(['status' => VehicleStatus::Rented]); // still ours, just out on a trip
    expect(quickAnswer($this->get('/cars/suv-rental')->getContent()))->toContain('$80');
});

it('shows no price when none of that type is in stock', function () {
    $html = $this->get('/cars/suv-rental')->assertOk()->getContent();
    preg_match('#<main\b.*?</main>#s', $html, $main);

    expect(html_entity_decode(strip_tags($main[0])))->not->toMatch('/\$\d/')
        ->and($html)->not->toContain('data-from-price')->toContain('Check availability');
});

it('only says what the data says: no convertible claim, the seat count from the fleet', function () {
    $sport = $this->get('/cars/convertible-sports-car-rental')->getContent();
    preg_match('#<main\b.*?</main>#s', $sport, $m);
    expect(strtolower(strip_tags($m[0])))->not->toContain('convertible');

    $this->get('/cars/passenger-van-rental')->assertSee('12 seats');
});

it('writes the plural of SUV as SUVs, not SUVS', function () {
    $this->get('/cars/suv-rental')->assertSee('Which SUVs can I rent?')->assertDontSee('SUVS');
});

it('has a simple page for each airport and area: a photo hero, three steps, a map and no prices', function (string $slug, string $mustSay) {
    $html = $this->get("/locations/{$slug}")->assertOk()->getContent();
    preg_match('#<main\b.*?</main>#s', $html, $main);

    expect(mainWords($html))->toBeLessThanOrEqual(800)
        ->and(html_entity_decode(strip_tags($main[0])))->not->toMatch('/\$\d/')
        ->and(quickAnswer($html))->toContain($mustSay)->toContain('book')
        ->and(substr_count($html, 'data-step '))->toBe(3)
        ->and($html)->toContain('data-place-hero')->toContain('https://www.google.com/maps')->toContain('Last updated')
        ->toMatch('/data-coast-map[^>]*x-reveal/'); // the pins and routes only show once the map is revealed
})->with([
    ['destin-fort-walton-beach-airport-vps', 'VPS'],
    ['northwest-florida-beaches-airport-ecp', 'ECP'],
    ['destin-executive-airport-dts', 'DTS'],
    ['miramar-beach', 'free'],
    ['30a', 'deliver'],
    ['destin', 'deliver'],
]);

it('never shows where the car is parked or where the keys are on public pages', function (string $path) {
    $html = $this->get($path)->assertOk()->getContent();

    foreach (['Short-term lot', 'row C', 'row B', 'Main visitor lot', 'lockbox', 'Lockbox', 'driver-side', 'keys back in'] as $secret) {
        expect($html)->not->toContain($secret);
    }
})->with(['/locations/destin-fort-walton-beach-airport-vps', '/locations/northwest-florida-beaches-airport-ecp', '/locations/destin-executive-airport-dts', '/locations/30a', '/delivery', '/llms.txt', '/llms-full.txt']);

it('says one of our team gives you the keys, without the spot or the email', function () {
    $html = $this->get('/locations/destin-fort-walton-beach-airport-vps')->getContent();
    preg_match('#<main\b.*?</main>#s', $html, $main);

    expect(quickAnswer($html))->toContain('one of our team gives you the keys')
        ->and($main[0])->not->toContain('exact spot')->not->toContain('how to get the keys')
        ->and(preg_match('#data-place-hero.*?</section>#s', $html, $hero) ? $hero[0] : '')->not->toContain('<img'); // a simple header, no photo banner
});

it('shows the drive from the office only once the owner has entered it', function () {
    $this->get('/locations/destin-executive-airport-dts')->assertDontSee('minute drive');

    Location::where('code', 'dts')->update(['drive_miles' => 9, 'drive_minutes' => 15]);
    $this->get('/locations/destin-executive-airport-dts')->assertSee('9 miles, about a 15-minute drive', false);
});

it('hides an airport page when that airport is switched off', function () {
    Setting::where('key', 'delivery.places')->update(['value' => json_encode(['office', 'vps', 'custom'])]);
    app(Policy::class)->flush();

    $this->get('/locations/destin-executive-airport-dts')->assertNotFound();
    expect(app(LandingPages::class)->placeSlugs())->not->toContain('destin-executive-airport-dts');
});

it('links the new pages from the nav, the footer, the Cars and Locations pages and the delivery page', function () {
    $home = $this->get('/')->getContent();
    $cars = $this->get('/cars')->getContent();
    $places = $this->get('/locations')->getContent();
    $delivery = $this->get('/delivery')->getContent();

    expect($home)->toContain('href="'.route('cars.index').'"')->toContain('href="'.route('locations.index').'"');
    foreach (app(LandingPages::class)->carSlugs() as $slug) {
        expect($cars)->toContain(url("/cars/{$slug}"));
    }
    foreach (app(LandingPages::class)->placeSlugs() as $slug) {
        expect($places)->toContain(url("/locations/{$slug}"))
            ->and($delivery)->toContain(url("/locations/{$slug}"));
    }
    preg_match('#<nav aria-label="Main">.*?</nav>#s', $home, $nav);
    expect($nav[0])->toContain(url('/cars'))->toContain(url('/locations'));
});

it('shows the locations list as simple photo cards, with no fees and nothing internal', function () {
    setPolicy('delivery.airport_fee_cents', 4500);
    $html = $this->get('/locations')->assertOk()->getContent();
    preg_match('#<main\b.*?</main>#s', $html, $main);
    $text = html_entity_decode(strip_tags($main[0]));

    expect($html)->toContain('data-index-hero')
        ->and(substr_count($html, 'data-place-card'))->toBe(count(app(LandingPages::class)->placeSlugs()))
        ->and($text)->not->toMatch('/\$\d/')->not->toContain('Self-service')->not->toContain('each way')
        ->and($html)->toContain('Last updated');
});

it('shows the cars list as photo cards with a "from" price only for types in stock', function () {
    Vehicle::factory()->for(VehicleClass::firstWhere('name', 'Toyota Camry'))->create();
    $html = $this->get('/cars')->assertOk()->getContent();
    preg_match('#<main\b.*?</main>#s', $html, $main);
    preg_match_all('/\$[\d,]+/', html_entity_decode(strip_tags($main[0])), $prices);

    expect($html)->toContain('data-index-hero')
        ->and(substr_count($html, 'data-type-card'))->toBe(count(app(LandingPages::class)->carSlugs()))
        ->and(array_values(array_unique($prices[0])))->toBe(['$79']);
});
