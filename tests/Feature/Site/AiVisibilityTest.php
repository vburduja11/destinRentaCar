<?php

use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Models\Setting;
use App\Models\VehicleClass;
use Database\Seeders\AirportHandoffSampleSeeder;
use Database\Seeders\FleetCatalogSeeder;
use Database\Seeders\SamplePricesSeeder;
use Database\Seeders\ZipCodeSeeder;

/* SEO part 4: llms.txt / llms-full.txt from the settings, the FAQ people actually ask, "Last updated". */

beforeEach(function () {
    seedSettings();
    (new FleetCatalogSeeder)->run();
    (new ZipCodeSeeder)->run();
    (new SamplePricesSeeder)->run();
    (new AirportHandoffSampleSeeder)->run();
});

function setSetting(string $key, mixed $value): void
{
    Setting::where('key', $key)->update(['value' => json_encode($value)]);
    app(Policy::class)->flush();
}

it('serves llms.txt: who we are, places, classes with prices, how it works, contact and key URLs', function () {
    $txt = $this->get('/llms.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->getContent();

    expect($txt)->toStartWith('# Destin Rent A Car')
        ->toContain('80 Seascape Dr, Miramar Beach, FL 32550')
        ->toContain('(850) 629-9209')
        ->toContain('Toyota Camry or similar: from $79 a day')
        ->toContain('VPS')
        ->toContain('$250')
        ->toContain('Cancel for free up to 48 hours before pickup')
        ->toContain('['.'SUV Rental'.']('.url('/cars/suv-rental').')')
        ->toContain(url('/llms-full.txt'))
        ->not->toContain('SAMPLE');
});

it('serves llms-full.txt with every FAQ answer and the car and place pages, never stale', function () {
    $txt = $this->get('/llms-full.txt')->assertOk()->getContent();
    expect($txt)->toContain('Is there a security deposit?')->toContain('one of our team gives you the keys')->not->toContain('Short-term lot');

    VehicleClass::where('slug', 'toyota-camry')->update(['daily_rate_cents' => 8400]);
    expect($this->get('/llms.txt')->getContent())->toContain('Toyota Camry or similar: from $84 a day');
});

it('answers the questions people ask, from the settings', function () {
    setSetting('drivers.under_25_rule', 'surcharge');
    $html = $this->get('/faq')->assertOk()->getContent();

    foreach ([
        'How old do I need to be to rent?' => 'at least 21',
        'Is there a young-driver fee?' => '$50 a day',
        'Is there a security deposit?' => '$250',
        'Can I pay with a debit card?' => 'debit cards',
        'How does airport pickup work?' => 'self-service',
        'Can I return after hours?' => '$50',
    ] as $question => $answer) {
        expect($html)->toContain(e($question))->toContain($answer);
    }
});

it('keeps unanswered questions waiting for the owner instead of guessing', function () {
    $html = $this->get('/faq')->getContent();

    expect($html)->toContain('Can I drive the golf cart on the street?')
        ->toContain('What license do I need for the passenger van?')
        ->toContain('What about insurance?');
    // Not set yet, or still a SAMPLE text: "call or text us", and left out of the FAQPage data.
    expect($html)->not->toContain('SAMPLE:');

    setSetting('site.golf_cart_rules', 'Street-legal golf carts may drive on roads with a speed limit of 35 mph or less.');
    $this->get('/faq')->assertSee('roads with a speed limit of 35 mph or less');
});

it('shows a visible last-updated date on the info pages', function (string $path) {
    $this->get($path)->assertSee('Last updated');
})->with(['/faq', '/how-it-works', '/delivery']);

it('lets the owner fill in the website answers on Business details', function () {
    expect(PolicyCatalog::field('site.golf_cart_rules')->label)->toBe('Golf cart street rules')
        ->and(PolicyCatalog::field('site.passenger_van_license')->label)->toBe('Passenger van license');
});
