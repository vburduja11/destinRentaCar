<?php

use App\Models\VehicleClass;
use Database\Seeders\FleetCatalogSeeder;

/* Homepage, Figma "Website — Homepage" (desktop 274:1357, mobile 287:526). */

beforeEach(function () {
    seedSettings();
    (new FleetCatalogSeeder)->run();
});

it('shows the hero, navigation and search from the design', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('lang="en-US"', false)
        ->assertSeeInOrder(['Rent a car', 'Cars', 'Locations', 'How it works', 'FAQ', 'My booking'])
        ->assertSee('Drive the')
        ->assertSee('Emerald')
        ->assertSee('Destin · 30A · Miramar Beach')
        ->assertSee('Find a car')
        ->assertSee('Return somewhere else')
        ->assertSee('action="'.route('book').'"', false);
});

it('reads the phone, email and address from the business settings', function () {
    setPolicy('business.phone', '(555) 010-0199');

    $this->get('/')
        ->assertSee('Call or Text (555) 010-0199')
        ->assertSee('href="tel:+15550100199"', false)
        ->assertSee('info@destinrentacar.com')
        ->assertSee('80 Seascape Dr, Miramar Beach, FL 32550')
        ->assertDontSee('(850) 629-9209');
});

it('lists every car shown online with its real daily rate', function () {
    VehicleClass::where('slug', 'mercedes-benz-c-class')->update(['shown_online' => false]);

    $this->get('/')
        ->assertSee('Ford Mustang or Similar')
        ->assertSee('Bentley Grand Tourer or Similar')
        ->assertSee('Titan 6 EV golf car')
        ->assertSee('$89')
        ->assertSee('$499')
        ->assertDontSee('Mercedes-Benz C-Class')
        ->assertDontSee('$XX');
});

it('only offers type chips for types the fleet has', function () {
    VehicleClass::where('category', 'cargo_van')->delete();

    $this->get('/')
        ->assertSee('Pontoon boats')
        ->assertSee('Golf cars')
        ->assertDontSee('Cargo vans');
});

it('answers FAQs from the business rules and never shows a made-up amount', function () {
    setPolicy('drivers.min_age', 25);
    setPolicy('money.deposit_default_cents', null);

    $this->get('/')
        ->assertSee('How old do I need to be to rent?')
        ->assertSee('at least 25 years old')
        ->assertSee('Is there a security deposit?')
        ->assertDontSee('$XXX')
        ->assertSee('Call or text us and we will confirm');
});

it('shows the deposit when the owner has set it', function () {
    setPolicy('money.deposit_default_cents', 25000);

    $this->get('/')->assertSee('A refundable hold of $250.00');
});

it('hides owner-approval texts and placeholder reviews while approval labels are off', function () {
    config(['drc.approval_labels' => false]);

    $this->get('/')
        ->assertDontSee('Photo rights to confirm')
        ->assertDontSee('Needs client approval')
        ->assertDontSee('Policy pending')
        ->assertDontSee('Price to be confirmed')
        ->assertDontSee('Placeholder review');
});

it('offers only the contact methods the business has set up', function () {
    setPolicy('business.whatsapp', null);
    setPolicy('business.instagram_url', 'https://instagram.com/example');

    $this->get('/')
        ->assertSee('Talk to us')
        ->assertSee('Text message')
        ->assertSee('Instagram')
        ->assertSee('href="https://instagram.com/example"', false)
        ->assertDontSee('WhatsApp');
});

it('self-hosts fonts and calls no outside font service', function () {
    $html = $this->get('/')->getContent();

    expect($html)->not->toContain('fonts.googleapis.com')
        ->not->toContain('fonts.gstatic.com')
        ->not->toContain('fonts.bunny.net');

    expect(file_get_contents(resource_path('css/app.css')))->toContain("@import './tokens.css'");
    expect(file_get_contents(resource_path('css/tokens.css')))->toContain("font-family: 'Geist'")
        ->toContain('../fonts/geist/Geist-Variable.woff2');
});

it('ships every motion keyframe the D7 spec names, with a reduced-motion fallback', function () {
    $css = file_get_contents(resource_path('css/motion.css'));

    foreach (['drc-settle', 'drc-roll-in', 'drc-blink', 'drc-grow-x', 'drc-ride', 'drc-glow', 'drc-wave', 'drc-scan', 'drc-wobble', 'drc-fall'] as $keyframe) {
        expect($css)->toContain('@keyframes '.$keyframe);
    }

    expect($css)->toContain('prefers-reduced-motion: reduce');
});
