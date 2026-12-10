<?php

use App\Models\BusinessHour;
use Database\Seeders\FleetCatalogSeeder;

/* QA BUG-10 / spec §4.1: sitemap, robots, canonical URLs, AutoRental structured data, one h1, lazy responsive images. */

beforeEach(function () {
    seedSettings();
    (new FleetCatalogSeeder)->run();
});

it('lists the public pages in sitemap.xml and nothing private', function () {
    $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();

    foreach ([url('/'), route('book'), route('delivery'), route('how-it-works'), route('faq'), route('legal', 'terms'), route('legal', 'privacy'), route('legal', 'cancellation')] as $url) {
        expect($xml)->toContain('<loc>'.$url.'</loc>');
    }
    expect($xml)->toStartWith('<?xml version="1.0" encoding="UTF-8"?>')
        ->toContain('http://www.sitemaps.org/schemas/sitemap/0.9')
        ->not->toContain('/admin')->not->toContain('/my-booking');
});

it('points robots.txt at the sitemap and keeps private areas out', function () {
    $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('Sitemap: '.url('/sitemap.xml'))
        ->assertSee('Disallow: /admin')->assertSee('Disallow: /my-booking')->assertSee('Disallow: /booking/');
});

it('gives every public page a canonical URL without the query string', function () {
    $this->get('/')->assertSee('<link rel="canonical" href="'.url('/').'">', false);
    $this->get('/faq?utm_source=x')->assertSee('<link rel="canonical" href="'.route('faq').'">', false);
});

it('describes the business as an AutoRental from the business details', function () {
    BusinessHour::create(['weekday' => 1, 'is_closed' => false, 'opens_at' => '08:00', 'closes_at' => '18:00']);
    BusinessHour::create(['weekday' => 0, 'is_closed' => true]);
    $html = $this->get('/')->assertOk()->getContent();

    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
    $data = collect($m[1])->map(fn ($j) => json_decode($j, true, flags: JSON_THROW_ON_ERROR))->firstWhere('@type', 'AutoRental');

    expect($data)->not->toBeNull()
        ->and($data['@context'])->toBe('https://schema.org')
        ->and($data['name'])->toBe('Destin Rent A Car')
        ->and($data['url'])->toBe(url('/'))
        ->and($data['address'])->toMatchArray(['@type' => 'PostalAddress', 'streetAddress' => '80 Seascape Dr', 'addressLocality' => 'Miramar Beach', 'addressRegion' => 'FL', 'postalCode' => '32550', 'addressCountry' => 'US'])
        ->and($data['openingHoursSpecification'])->toBe([['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/Monday', 'opens' => '08:00', 'closes' => '18:00']]);
});

it('renders a single h1 on the homepage, with the mobile hero still a level-1 heading', function () {
    $html = $this->get('/')->getContent();

    expect(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->toContain('id="m-hero-title" role="heading" aria-level="1"');
});

it('lazy-loads every image below the fold, with its size and a smaller file for phones', function () {
    $html = $this->get('/')->getContent();
    preg_match_all('/<img\b[^>]*>/', $html, $m);

    foreach ($m[0] as $img) {
        if (str_contains($img, 'fetchpriority="high"')) {
            continue;   // the hero photo, above the fold
        }
        expect($img)->toContain('loading="lazy"')->toContain('decoding="async"')->toMatch('/\bwidth="\d+"/')->toMatch('/\bheight="\d+"/');
    }
    expect($html)->toContain('hero-mustang-768.webp 768w')->toContain('hero-mustang.webp 1536w');
    expect(public_path('images/site/hero-mustang-768.webp'))->toBeFile();
});
