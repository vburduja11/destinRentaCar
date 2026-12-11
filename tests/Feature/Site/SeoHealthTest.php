<?php

use App\Domain\Site\Seo\SeoHealth;
use App\Filament\Clusters\Agency\Pages\SeoHealthPage;
use Database\Seeders\AirportHandoffSampleSeeder;
use Database\Seeders\FleetCatalogSeeder;
use Database\Seeders\SamplePricesSeeder;
use Database\Seeders\ZipCodeSeeder;
use Livewire\Livewire;

/* SEO part 6: the admin "SEO health" panel. Checks run in their own process (php artisan seo:health). */

beforeEach(function () {
    Storage::fake('local');
    seedSettings();
    (new FleetCatalogSeeder)->run();
    (new ZipCodeSeeder)->run();
    (new SamplePricesSeeder)->run();
    (new AirportHandoffSampleSeeder)->run();
});

it('finds missing or long titles and descriptions, missing schema, extra h1s, bad images and broken links', function () {
    $html = '<html><head><title>'.str_repeat('a', 88).'</title></head><body>'
        .'<h1>One</h1><h1>Two</h1><img src="/images/fleet/toyota-camry.webp"><a href="/nowhere">x</a><a href="/faq">FAQ</a></body></html>';

    $issues = app(SeoHealth::class)->analyse(url('/test'), $html, fn (string $path) => $path === '/faq' ? 200 : 404);

    expect($issues)->toContain('Title is 88 characters (60 at most)')
        ->toContain('No meta description')
        ->toContain('No structured data (JSON-LD)')
        ->toContain('2 h1 headings (should be 1)')
        ->toContain('Image without alt text: /images/fleet/toyota-camry.webp')
        ->toContain('Image without width and height: /images/fleet/toyota-camry.webp')
        ->toContain('Broken link: /nowhere (404)');
});

it('passes every public page today and saves the result for the panel', function () {
    $this->artisan('seo:health')->assertSuccessful()->execute();

    $report = app(SeoHealth::class)->last();
    expect($report['pages'])->not->toBeEmpty()
        ->and(collect($report['pages'])->flatMap(fn ($p) => $p['issues'])->all())->toBe([])
        ->and(collect($report['pages'])->pluck('url'))->toContain(url('/cars/suv-rental'));
});

it('shows the last check, with the name/address/phone check, to the agency only (phase 2)', function () {
    $this->artisan('seo:health')->assertSuccessful()->execute();

    Livewire::actingAs(agency())->test(SeoHealthPage::class)
        ->assertOk()->assertSee('SEO health')->assertSee('All clear')->assertSee(url('/cars/suv-rental'))
        ->assertSee('Name, address and phone')->assertDontSee('Missing or different');

    $this->actingAs(agency());
    $url = SeoHealthPage::getUrl();
    $this->actingAs(owner())->get($url)->assertForbidden();
    $this->actingAs(counterStaff())->get($url)->assertForbidden();
});
