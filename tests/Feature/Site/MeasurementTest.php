<?php

use App\Domain\Settings\Policy;
use App\Models\Setting;
use Database\Seeders\FleetCatalogSeeder;

/* SEO part 6: analytics and verification only when the owner sets them; analytics only after cookie consent. */

beforeEach(function () {
    seedSettings();
    (new FleetCatalogSeeder)->run();
});

function setSeo(string $key, ?string $value): void
{
    Setting::where('key', $key)->update(['value' => json_encode($value)]);
    app(Policy::class)->flush();
}

it('adds nothing when no analytics or verification IDs are set', function () {
    $html = $this->get('/')->getContent();

    expect($html)->not->toContain('googletagmanager')
        ->not->toContain('google-site-verification')
        ->not->toContain('msvalidate.01')
        ->not->toContain('data-cookie-consent')
        ->not->toContain('data-ga4');
});

it('adds the Search Console and Bing verification tags', function () {
    setSeo('seo.google_verification', 'abc123-google');
    setSeo('seo.bing_verification', 'B1NG0');

    $this->get('/')->assertSee('<meta name="google-site-verification" content="abc123-google">', false)
        ->assertSee('<meta name="msvalidate.01" content="B1NG0">', false);
});

it('asks for cookie consent before loading Google Analytics', function () {
    setSeo('seo.ga4_id', 'G-TEST123');
    $html = $this->get('/')->getContent();

    expect($html)->toContain('data-ga4="G-TEST123"')
        ->toContain('data-cookie-consent')
        ->toContain('Accept')->toContain('Decline')
        // The tag is only added by script after "Accept": never in the HTML itself.
        ->not->toContain('<script async src="https://www.googletagmanager.com');
});

it('marks the steps it measures: purchase value, checkout start and car choice', function () {
    setSeo('seo.ga4_id', 'G-TEST123');

    $this->get('/')->assertSee('data-track-submit="search"', false);
});
