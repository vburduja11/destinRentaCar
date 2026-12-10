<?php

use Database\Seeders\FleetCatalogSeeder;

/* Compact site footer (Figma "Site footer · Compact" 561:1486): small columns, not a second nav bar. */

beforeEach(function () {
    seedSettings();
    (new FleetCatalogSeeder)->run();
});

function footerHtml(string $path): string
{
    preg_match('#<footer[^>]*bg-deepest.*?</footer>#s', test()->get($path)->assertOk()->getContent(), $m);

    return $m[0];
}

it('groups the footer links in small Rent, Help and Contact columns', function (string $path) {
    $footer = footerHtml($path);

    foreach (['Rent', 'Help', 'Contact', 'Newsletter'] as $heading) {
        expect($footer)->toContain('>'.$heading.'</');
    }
    expect($footer)
        ->toContain('href="'.route('cars.index').'"')
        ->toContain('href="'.route('locations.index').'"')
        ->toContain('href="'.route('delivery').'"')
        ->toContain('href="'.route('how-it-works').'"')
        ->toContain('href="'.route('faq').'"')
        ->toContain('href="'.route('booking.manage').'"')
        ->toContain('Car rental in Miramar Beach, Destin and 30A.');
})->with(['/', '/faq', '/cars/suv-rental']);

it('keeps the legal links and the year in the bottom line', function () {
    $footer = footerHtml('/faq');

    expect($footer)
        ->toContain('href="'.route('legal', 'terms').'"')
        ->toContain('href="'.route('legal', 'privacy').'"')
        ->toContain('href="'.route('legal', 'cancellation').'"')
        ->toContain('© '.now()->year)
        ->toContain('Payments secured by Stripe');
});

it('no longer lists every car type and place in the footer', function () {
    $footer = footerHtml('/faq');

    expect($footer)->not->toContain(route('cars.show', 'suv-rental'))
        ->and($footer)->not->toContain('News from the Emerald Coast');
});
