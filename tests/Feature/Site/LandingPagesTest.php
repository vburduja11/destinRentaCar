<?php

use App\Domain\Settings\Policy;
use App\Domain\Site\Seo\LandingPages;
use App\Models\Location;
use App\Models\Setting;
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

it('has a page for each car type, 600 to 1,200 words, with a quick answer and a way to book', function (string $slug, string $car) {
    $html = $this->get("/cars/{$slug}")->assertOk()->getContent();
    $class = VehicleClass::firstWhere('name', $car);

    expect(mainWords($html))->toBeGreaterThanOrEqual(600)->toBeLessThanOrEqual(1200)
        ->and(quickAnswer($html))->toContain('$'.number_format($class->daily_rate_cents / 100))
        ->toContain('80 Seascape Dr, Miramar Beach')
        ->toContain('book')
        ->and($html)->toContain('href="'.route('book'))
        ->toContain('Last updated');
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

it('only says what the data says: no convertible claim, the seat count from the fleet', function () {
    $sport = $this->get('/cars/convertible-sports-car-rental')->getContent();
    preg_match('#<main\b.*?</main>#s', $sport, $m);
    expect(strtolower(strip_tags($m[0])))->not->toContain('convertible');

    $this->get('/cars/passenger-van-rental')->assertSee('12 seats');
});

it('writes the plural of SUV as SUVs, not SUVS', function () {
    $this->get('/cars/suv-rental')->assertSee('The SUVs you can rent')->assertDontSee('SUVS');
});

it('has a page for each airport and area, 600 to 1,200 words, with fees, pickup steps and a map', function (string $slug, string $mustSay) {
    $html = $this->get("/locations/{$slug}")->assertOk()->getContent();

    expect(mainWords($html))->toBeGreaterThanOrEqual(600)->toBeLessThanOrEqual(1200)
        ->and(quickAnswer($html))->toContain($mustSay)->toContain('book')
        ->and($html)->toContain('data-coast-map')->toContain('https://www.google.com/maps')
        ->toContain('Last updated');
})->with([
    ['destin-fort-walton-beach-airport-vps', '$60'],
    ['northwest-florida-beaches-airport-ecp', '$95'],
    ['destin-executive-airport-dts', '$35'],
    ['miramar-beach', 'free'],
    ['30a', 'deliver'],
    ['destin', 'deliver'],
]);

it('explains airport self-service with the parking and key spot from the settings', function () {
    $html = $this->get('/locations/destin-fort-walton-beach-airport-vps')->getContent();

    expect(quickAnswer($html))->toContain('Short-term lot, row C, spots 10–14')->toContain('lockbox');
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

it('links the new pages from the nav, the footer, the home page and the delivery page', function () {
    $home = $this->get('/')->getContent();
    $delivery = $this->get('/delivery')->getContent();

    foreach (app(LandingPages::class)->carSlugs() as $slug) {
        expect($home)->toContain(url("/cars/{$slug}"));
    }
    foreach (app(LandingPages::class)->placeSlugs() as $slug) {
        expect($home)->toContain(url("/locations/{$slug}"))
            ->and($delivery)->toContain(url("/locations/{$slug}"));
    }
    preg_match('#<nav aria-label="Main">.*?</nav>#s', $home, $nav);
    expect($nav[0])->toContain(url('/cars'))->toContain(url('/locations'));
});
