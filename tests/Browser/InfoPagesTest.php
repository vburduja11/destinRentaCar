<?php

use Database\Seeders\FleetCatalogSeeder;

/* Info pages (Figma page 3:3) at 1440 and 390, with their interactions. */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    setPolicy('delivery.places', ['office', 'vps', 'ecp', 'dts', 'custom']);
});

it('renders the info pages without errors on desktop and mobile', function (int $w, int $h) {
    foreach (['/delivery' => 'where your trip starts.', '/how-it-works' => 'steps.', '/faq' => 'answers.'] as $url => $text) {
        visit($url)->resize($w, $h)->assertSee($text)->assertNoJavaScriptErrors()->assertNoConsoleLogs();
    }
})->with([[1440, 900], [390, 844]]);

it('lights up a route on the coast map when a place is pointed at', function () {
    $page = visit('/delivery')->resize(1440, 900);

    $page->hover('button:has-text("ECP airport")')
        ->assertAttributeContains('#drc-route-ecp', 'class', 'is-active')
        ->assertAttributeContains('#drc-route-vps', 'class', 'is-dim')
        ->assertNoJavaScriptErrors();
});

/** Distance between the car and the end of a drive path, in map units. */
function carGap($page, string $key): float
{
    return (float) $page->script(<<<JS
        (() => {
            const p = document.getElementById('drc-drive-{$key}');
            const end = p.getPointAtLength(p.getTotalLength());
            const car = document.querySelector('.drc-map-car').transform.baseVal.consolidate().matrix;
            return Math.hypot(car.e - end.x, car.f - end.y);
        })()
    JS);
}

it('drives the car from the office to a place when it is clicked', function () {
    $page = visit('/delivery')->resize(1440, 900);

    $page->click('button:has-text("VPS airport")')->wait(4);
    expect(carGap($page, 'vps'))->toBeLessThan(2);
    $page->assertSee('VPS airport');

    $page->click('[aria-label="Drive from our office to Destin"]')->wait(4);
    expect(carGap($page, 'destin'))->toBeLessThan(2);
    $page->assertSee('Enter your address when you book')->assertNoJavaScriptErrors();
});

it('drives there with the keyboard too', function () {
    $page = visit('/delivery')->resize(1440, 900);

    $page->script("document.querySelector('[aria-label=\"Drive from our office to Seaside\"]').focus()");
    $page->keys('[aria-label="Drive from our office to Seaside"]', 'Enter')->wait(4);

    expect(carGap($page, 'seaside'))->toBeLessThan(2);
});

it('filters FAQ questions as you type and offers a call when nothing matches', function () {
    $page = visit('/faq')->resize(1440, 900);

    $page->type('#faq-search', 'deposit')
        ->assertSee('Is there a security deposit?')
        ->assertDontSee('Is mileage limited?')
        ->clear('#faq-search')
        ->type('#faq-search', 'submarine')
        ->assertSee('No question matches')
        ->click('Clear search')
        ->assertSee('Is mileage limited?')
        ->assertNoJavaScriptErrors();
});

it('moves the how-it-works road to the step being read', function () {
    $page = visit('/how-it-works')->resize(1440, 900);

    $page->click('a[href="#step-3"]')
        ->wait(1)
        ->assertAttribute('a[href="#step-3"]', 'aria-current', 'step')
        ->assertNoJavaScriptErrors();
});
