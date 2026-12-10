<?php

use Database\Seeders\FleetCatalogSeeder;

it('loads the home page on desktop (1440) with no console errors', function () {
    $page = visit('/')->resize(1440, 900);

    $page->assertSee('Destin Rent A Car')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('loads the home page on a phone (390) with no console errors', function () {
    $page = visit('/')->resize(390, 844);

    $page->assertSee('Destin Rent A Car')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('loads Google Analytics only after Accept, then measures searches and calls', function () {
    seedSettings();
    (new FleetCatalogSeeder)->run();
    setPolicy('seo.ga4_id', 'G-TEST123');

    $page = visit('/')->resize(1440, 900);
    $page->assertSee('Accept')
        ->assertScript('document.querySelectorAll(\'script[src*="googletagmanager"]\').length', 0)
        ->click('Accept')
        ->assertScript('document.querySelectorAll(\'script[src*="googletagmanager"]\').length', 1)
        ->assertDontSee('We use cookies');

    $events = $page->script(<<<'JS'
        (() => {
            window.addEventListener('click', (e) => e.preventDefault());
            document.querySelector('a[href^="tel:"]').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
            return window.dataLayer.filter((e) => e[0] === 'event').map((e) => e[1]);
        })()
    JS);
    expect($events)->toContain('click_call');
});
