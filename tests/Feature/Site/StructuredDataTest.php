<?php

use App\Domain\Settings\BusinessIdentity;
use App\Domain\Settings\Policy;
use App\Domain\Site\Seo\PublicPages;
use App\Models\Setting;
use App\Models\VehicleClass;
use Database\Seeders\AirportHandoffSampleSeeder;
use Database\Seeders\FleetCatalogSeeder;
use Database\Seeders\SamplePricesSeeder;
use Database\Seeders\ZipCodeSeeder;

/* SEO part 2: JSON-LD on every public page, valid and matching the settings. */

beforeEach(function () {
    seedSettings();
    (new FleetCatalogSeeder)->run();
    (new ZipCodeSeeder)->run();
    (new SamplePricesSeeder)->run();
    (new AirportHandoffSampleSeeder)->run();
});

/** @return list<array<string, mixed>> every JSON-LD node on the page (graphs flattened) */
function jsonLd(string $html): array
{
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
    $nodes = [];
    foreach ($m[1] as $json) {
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        expect($data['@context'] ?? null)->toBe('https://schema.org');
        foreach ($data['@graph'] ?? [$data] as $node) {
            expect($node)->toHaveKey('@type');
            $nodes[] = $node;
        }
    }

    return $nodes;
}

function nodeOf(array $nodes, string $type): ?array
{
    return collect($nodes)->first(fn ($n) => in_array($type, (array) $n['@type'], true));
}

it('outputs valid JSON-LD on every public page: the business, the website and the organization', function () {
    $business = app(BusinessIdentity::class);

    foreach (app(PublicPages::class)->urls() as $url) {
        $nodes = jsonLd($this->get($url)->assertOk()->getContent());
        $rental = nodeOf($nodes, 'AutoRental');

        expect($rental)->not->toBeNull("$url has AutoRental")
            ->and($rental['name'])->toBe($business->name())
            ->and($rental['telephone'])->toBe($business->phoneE164())
            ->and($rental['email'])->toBe($business->email())
            ->and($rental['address'])->toMatchArray(['streetAddress' => '80 Seascape Dr', 'addressLocality' => 'Miramar Beach', 'addressRegion' => 'FL', 'postalCode' => '32550'])
            ->and(collect($rental['areaServed'])->pluck('name')->all())->toBe(['Destin', 'Miramar Beach', '30A', 'Seaside', 'Santa Rosa Beach', 'Grayton Beach', 'WaterColor', 'Fort Walton Beach', 'Panama City Beach'])
            ->and($rental['priceRange'])->toBe('$79–$499 per day')
            ->and(nodeOf($nodes, 'WebSite')['url'])->toBe(url('/'))
            ->and(nodeOf($nodes, 'Organization')['logo'])->toStartWith(url('/'));

        if ($url !== url('/')) {
            $crumbs = nodeOf($nodes, 'BreadcrumbList');
            expect($crumbs)->not->toBeNull("$url has breadcrumbs")
                ->and($crumbs['itemListElement'][0]['item'])->toBe(url('/'))
                ->and(last($crumbs['itemListElement'])['item'])->toBe($url);
        }
    }
});

it('links only real social profiles, never placeholders', function () {
    Setting::where('key', 'business.facebook_url')->update(['value' => json_encode('https://www.example.com/destinrentacar-facebook')]);
    Setting::where('key', 'business.instagram_url')->update(['value' => json_encode('https://www.instagram.com/destinrentacar')]);
    app(Policy::class)->flush();

    $rental = nodeOf(jsonLd($this->get('/')->getContent()), 'AutoRental');

    expect($rental['sameAs'])->toBe(['https://www.instagram.com/destinrentacar']);
});

it('gives the FAQ page a FAQPage with only answered questions', function () {
    $faq = nodeOf(jsonLd($this->get('/faq')->getContent()), 'FAQPage');

    expect($faq['mainEntity'])->not->toBeEmpty();
    $questions = collect($faq['mainEntity'])->pluck('name');
    expect($questions)->toContain('Is there a security deposit?')
        ->and(collect($faq['mainEntity'])->firstWhere('name', 'Is there a security deposit?')['acceptedAnswer']['text'])->toContain('$250')
        ->and(collect($faq['mainEntity'])->pluck('acceptedAnswer.text')->implode(' '))->not->toContain('we will confirm');
});

it('gives How it works a HowTo with its four steps', function () {
    $howTo = nodeOf(jsonLd($this->get('/how-it-works')->getContent()), 'HowTo');

    expect(collect($howTo['step'])->pluck('name')->all())->toBe(['Book online', 'Paperwork done before you arrive', 'Pick up your car', 'Return and go']);
});

it('gives each car page a Product with the real daily price', function () {
    $nodes = jsonLd($this->get('/cars/suv-rental')->getContent());
    $products = collect($nodes)->filter(fn ($n) => $n['@type'] === 'Product')->keyBy('name');

    foreach (VehicleClass::whereIn('slug', ['ford-expedition-max', 'jeep-wrangler'])->get() as $class) {
        $offer = $products[$class->name.' or similar']['offers'];
        expect($offer['@type'])->toBe('Offer')
            ->and($offer['priceCurrency'])->toBe('USD')
            ->and($offer['price'])->toBe(number_format($class->daily_rate_cents / 100, 2, '.', ''))
            ->and($offer['priceSpecification']['unitText'])->toBe('DAY')
            ->and($offer['url'])->toBe(url('/cars/suv-rental'));
    }
});
