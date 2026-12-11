<?php

use App\Domain\Site\FaqCatalog;
use Database\Seeders\FleetCatalogSeeder;

/* Info pages, Figma "Website — Info pages (Delivery, How it works, FAQ)" (page 3:3). */

beforeEach(function () {
    seedSettings();
    (new FleetCatalogSeeder)->run();
    setPolicy('business.phone', '(555) 010-0199');
});

it('shows the delivery page with every place offered and the coast map', function () {
    setPolicy('delivery.places', ['office', 'vps', 'ecp', 'dts', 'custom']);

    $this->get('/delivery')
        ->assertOk()
        ->assertSee('We meet you')->assertSee('where your trip starts.')
        ->assertSee('Map of the Emerald Coast')
        ->assertSee('Choctawhatchee Bay')
        ->assertSee('id="drc-route-vps"', false)
        ->assertSee('id="drc-route-ecp"', false)
        ->assertSee('id="drc-route-dts"', false)
        ->assertSeeInOrder(['Our office', 'VPS airport', 'ECP airport', 'DTS airport', 'A spot you choose'])
        ->assertSee('80 Seascape Dr, Miramar Beach, FL 32550')
        ->assertSee('href="tel:+15550100199"', false)
        ->assertDontSee('$XX');
});

it('lets every place on the coast map be driven to from the Miramar Beach office', function () {
    setPolicy('delivery.places', ['office', 'vps', 'ecp', 'dts', 'custom']);

    $html = $this->get('/delivery')->assertOk()->getContent();

    foreach (['office', 'vps', 'ecp', 'dts', 'fort-walton-beach', 'destin', 'niceville', 'santa-rosa-beach', 'freeport', 'seaside', 'panama-city-beach', 'panama-city', 'gulf', 'bay', 'west-bay', 'us98'] as $key) {
        expect($html)->toContain('id="drc-drive-'.$key.'"')
            ->toContain("@click=\"go('{$key}')\"");
    }
    expect($html)->toContain('aria-label="Drive from our office to Destin"')
        ->toContain('aria-live="polite"')
        ->toContain('Tap a place and we drive the car there from our Miramar Beach office')
        ->not->toContain('animateMotion');
});

it('leaves places that are switched off out of the delivery page and its map', function () {
    setPolicy('delivery.places', ['office', 'vps']);

    $this->get('/delivery')
        ->assertOk()
        ->assertSee('id="drc-route-vps"', false)
        ->assertDontSee('id="drc-route-ecp"', false)
        ->assertDontSee('id="drc-drive-ecp"', false)
        ->assertDontSee('ECP airport')
        ->assertDontSee('A spot you choose');
});

it('keeps the delivery page simple: places without fees, each linked to its own page', function () {
    setPolicy('delivery.places', ['office', 'vps', 'ecp', 'dts', 'custom']);
    setPolicy('delivery.airport_fee_cents', 4500);
    $html = $this->get('/delivery')->assertOk()->getContent();
    preg_match('#<main\b.*?</main>#s', $html, $main);

    expect(html_entity_decode(strip_tags($main[0])))->not->toMatch('/\$\d/')->not->toContain('Shown at booking')->not->toContain('a fee each way')
        ->and(substr_count($html, 'data-place-card'))->toBe(5)
        ->and($html)->toContain('href="'.route('locations.show', 'destin-fort-walton-beach-airport-vps').'"')
        ->toContain('href="'.route('locations.show', '30a').'"')
        ->toContain('Free')
        ->and(substr_count($html, 'data-step '))->toBe(3);
});

it('shows delivery notice from rule 15 or asks people to call', function () {
    setPolicy('delivery.notice_hours', null);
    $this->get('/delivery')->assertSee('Call or text us to plan a delivery');

    setPolicy('delivery.notice_hours', 24);
    $this->get('/delivery')->assertSee('24 hours');
});

it('shows how it works from booking to return', function () {
    $this->get('/how-it-works')
        ->assertOk()
        ->assertSeeInOrder(['Book online', 'Paperwork done before you arrive', 'Pick up your car', 'Return and go'])
        ->assertSee('sign the rental agreement online')
        ->assertSee('good to go')
        ->assertSee('DRC-')
        ->assertSee('E, 1/4, 1/2, 3/4 or F')
        ->assertSee('What do I bring to pickup?')
        ->assertSee('Pay in full when you book')
        ->assertSee('Deposit hold at pickup')
        ->assertDontSee('$XX');
});

it('shows every FAQ group with answers built from the rules', function () {
    setPolicy('drivers.min_age', 25);
    setPolicy('money.deposit_default_cents', null);
    setPolicy('trip.min_days', 2);
    setPolicy('trip.max_days', 30);

    $this->get('/faq')
        ->assertOk()
        ->assertSeeInOrder(['Booking &amp; payment', 'Drivers &amp; documents', 'Pickup &amp; return', 'On the road'], false)
        ->assertSee('How do I pay?')
        ->assertSee('at least 25 years old')
        ->assertSee('from 2 to 30 days')
        ->assertSee('Call or text us and we will confirm at (555) 010-0199')
        ->assertDontSee('$XX');
});

it('groups the full FAQ and keeps every homepage question in it', function () {
    $groups = app(FaqCatalog::class)->grouped();

    expect(array_keys($groups))->toBe(['Booking & payment', 'Drivers & documents', 'Pickup & return', 'On the road']);

    $all = collect($groups)->flatten()->map->question;
    foreach (app(FaqCatalog::class)->all() as $faq) {
        expect($all)->toContain($faq->question);
    }
});

it('answers extra drivers and after-hours returns only from the rules', function () {
    setPolicy('drivers.max_additional_drivers', null);
    setPolicy('trip.after_hours_returns', null);
    $groups = collect(app(FaqCatalog::class)->grouped())->flatten()->keyBy->question;
    expect($groups['Can someone else drive?']->pending)->toBeTrue()
        ->and($groups['Can I return after hours?']->pending)->toBeTrue();

    setPolicy('drivers.max_additional_drivers', 2);
    setPolicy('drivers.additional_driver_fee_cents', 1500);
    setPolicy('drivers.additional_driver_fee_per', 'day');
    setPolicy('trip.after_hours_returns', 'not_allowed');
    $groups = collect(app(FaqCatalog::class)->grouped())->flatten()->keyBy->question;
    expect($groups['Can someone else drive?']->answer)->toContain('up to 2')->toContain('$15.00')
        ->and($groups['Can I return after hours?']->answer)->toContain('during office hours');
});

it('links the navigation, footer and mobile menu to the info pages', function () {
    $this->get('/')
        ->assertSee('href="'.route('delivery').'"', false)
        ->assertSee('href="'.route('how-it-works').'"', false)
        ->assertSee('href="'.route('faq').'"', false)
        ->assertDontSee(route('home').'#delivery', false)
        ->assertDontSee(route('home').'#faq', false);
});

it('says one of our team gives you the keys at the airport, with nothing internal or about paying', function () {
    setPolicy('delivery.places', ['office', 'vps']);
    $html = $this->get('/delivery')->assertOk()->getContent();

    expect($html)->toContain('one of our team gives you the keys')->toContain('Paperwork done online');
    foreach (['self-service', 'lot, row and spot', 'where to find the keys', 'Car dropped off', 'pay in full', 'paid in full', 'Leave the keys'] as $secret) {
        expect(stripos(strip_tags($html), $secret))->toBeFalse("/delivery still says \"{$secret}\"");
    }
});

it('leaves the airport step out when no airport is offered', function () {
    setPolicy('delivery.places', ['office']);

    $this->get('/delivery')->assertOk()->assertDontSee('one of our team gives you the keys');
    expect(collect(app(FaqCatalog::class)->grouped()['Pickup & return'])->pluck('question'))
        ->not->toContain('How does airport pickup work?');
});
