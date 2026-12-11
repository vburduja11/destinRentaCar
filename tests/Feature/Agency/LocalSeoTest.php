<?php

use App\Domain\Agency\NapCheck;
use App\Domain\Settings\Policy;
use App\Domain\Site\Seo\DirectAnswers;
use App\Filament\Clusters\Agency\Pages\GoogleBusinessProfile;
use App\Filament\Clusters\Agency\Pages\SearchSettings;
use App\Models\BusinessHour;
use App\Models\Location;
use Livewire\Livewire;

/* SEO phase 2 · local SEO, structured data from settings, and the AI answer blocks. */

beforeEach(fn () => seedSite());

function autoRental(string $html): array
{
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

    return collect($m[1])->map(fn ($j) => json_decode($j, true))->firstWhere('@type', 'AutoRental');
}

it('builds the AutoRental schema from the agency settings: areas, price range, profiles, geo', function () {
    Location::query()->where('type', 'office')->update(['latitude' => null, 'longitude' => null]);
    BusinessHour::query()->forceCreate(['weekday' => 1, 'is_closed' => false, 'opens_at' => '08:00', 'closes_at' => '18:00']);
    setPolicy('seo.area_served', "Destin\nSeaside");
    setPolicy('seo.price_range', '$$');
    setPolicy('seo.gbp_url', 'https://maps.app.goo.gl/abc123');
    setPolicy('seo.same_as', "https://www.yelp.com/biz/destin-rent-a-car\nhttps://example.com/fake");
    setPolicy('seo.latitude', '30.3790');
    setPolicy('seo.longitude', '-86.3610');

    $node = autoRental($this->get('/')->getContent());

    expect(collect($node['areaServed'])->pluck('name')->all())->toBe(['Destin', 'Seaside'])
        ->and($node['priceRange'])->toBe('$$')
        ->and($node['hasMap'])->toBe('https://maps.app.goo.gl/abc123')
        ->and($node['sameAs'])->toContain('https://www.yelp.com/biz/destin-rent-a-car')->not->toContain('https://example.com/fake')
        ->and($node['geo'])->toBe(['@type' => 'GeoCoordinates', 'latitude' => 30.379, 'longitude' => -86.361])
        ->and($node['openingHoursSpecification'][0])->toMatchArray(['opens' => '08:00', 'closes' => '18:00']);
});

it('shows a rating only when the agency sets both real numbers', function () {
    setPolicy('seo.rating_value', '4.9');
    expect(autoRental($this->get('/')->getContent()))->not->toHaveKey('aggregateRating');

    setPolicy('seo.rating_count', '212');
    $html = $this->get('/')->getContent();
    expect(autoRental($html)['aggregateRating'])->toMatchArray(['ratingValue' => 4.9, 'reviewCount' => 212])
        ->and($html)->toContain('data-rating');
});

it('has a contact page with the same name, address and phone, hours and a map that loads only when asked', function () {
    $html = $this->get('/contact')->assertOk()->getContent();

    expect($html)->toContain('Destin Rent A Car')->toContain('80 Seascape Dr, Miramar Beach, FL 32550')->toContain('(850) 629-9209')
        ->toContain('Show the map')->toContain('https://www.google.com/maps?q=')->toContain('<template x-if="show">')
        ->and(app(NapCheck::class)->run())->each(fn ($row) => $row->toMatchArray(['name' => true, 'address' => true, 'phone' => true]));
});

it('flags a name, address or phone that differs', function () {
    expect(app(NapCheck::class)->compare('Destin Rent A Car, 80 Seascape Dr, Miramar Beach, FL 32550, (850) 629-9209'))->toBe(['name' => true, 'address' => true, 'phone' => true])
        ->and(app(NapCheck::class)->compare('Destin Car Rental, 81 Seascape Dr, Miramar Beach 32550, 850-629-0000'))->toBe(['name' => false, 'address' => false, 'phone' => false]);
});

it('opens every key page with a 40–60 word answer, a facts table, question headings and a date', function (string $path, string $key) {
    $html = $this->get($path)->assertOk()->getContent();
    preg_match('#data-direct-answer[^>]*>(.*?)</p>#s', $html, $m);
    $words = DirectAnswers::words(html_entity_decode(strip_tags($m[1] ?? '')));

    expect($words)->toBeGreaterThanOrEqual(40)->toBeLessThanOrEqual(60)
        ->and($html)->toContain('data-facts-table')->toContain('Last updated')
        ->and(preg_match_all('#<h2\b[^>]*>[^<]*\?</h2>#', $html))->toBeGreaterThanOrEqual(in_array($key, ['car', 'place', 'delivery', 'how'], true) ? 1 : 0);
})->with([
    ['/', 'home'], ['/cars', 'cars'], ['/cars/suv-rental', 'car'], ['/locations', 'locations'],
    ['/locations/destin-fort-walton-beach-airport-vps', 'place'], ['/delivery', 'delivery'], ['/how-it-works', 'how'], ['/faq', 'faq'],
]);

it('keeps delivery fees out of the facts tables unless the agency turns them on', function () {
    expect(app(DirectAnswers::class)->facts('faq'))->not->toContain(fn ($r) => $r[0] === 'Delivery fees');
    setPolicy('seo.facts_delivery_fees', true);
    expect(collect(app(DirectAnswers::class)->facts('faq'))->pluck(0)->all())->toContain('Delivery fees');
});

it('saves the search settings and the GBP checklist for the agency', function () {
    $this->actingAs(agency());
    Livewire::test(SearchSettings::class)
        ->set('data.seo__ga4_id', 'not-ga')->call('save')->assertHasErrors('data.seo__ga4_id')
        ->set('data.seo__ga4_id', 'G-ABC123XYZ')->set('data.seo__indexnow_key', 'a1b2c3d4e5f6a7b8')->call('save')->assertHasNoErrors();
    expect(app(Policy::class)->get('seo.ga4_id'))->toBe('G-ABC123XYZ');

    Livewire::test(GoogleBusinessProfile::class)
        ->assertSee('Car rental agency')->assertSee('80 Seascape Dr, Miramar Beach, FL 32550')->assertSee('SUV Rental')
        ->set('done', ['claimed', 'phone'])->call('save');
    expect(app(Policy::class)->get('seo.gbp_checklist'))->toBe(['claimed', 'phone']);
});
