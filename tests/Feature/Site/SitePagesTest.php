<?php

beforeEach(function () {
    seedSettings();
    setPolicy('business.phone', '(555) 010-0199');
});

it('shows the manage booking page with ways to reach us', function () {
    $this->get('/my-booking')
        ->assertOk()
        ->assertSee('Manage my booking')
        ->assertSee('DRC-', false)
        ->assertSee('tel:+', false);
});

it('tells airport renters what Manage My Booking will show them', function () {
    setPolicy('delivery.places', ['office', 'vps']);

    $this->get('/my-booking')
        ->assertSee('Picking up at the airport?')
        ->assertSee('Good to go')
        ->assertSee('Car dropped off');
});

it('leaves the airport card off Manage My Booking when no airport is offered', function () {
    setPolicy('delivery.places', ['office']);

    $this->get('/my-booking')->assertDontSee('Picking up at the airport?');
});

it('shows legal pages without inventing terms', function (string $page, string $title) {
    $this->get("/legal/{$page}")
        ->assertOk()
        ->assertSee($title)
        ->assertSee('being prepared')
        ->assertDontSee('$XX');
})->with([
    ['terms', 'Rental terms'],
    ['privacy', 'Privacy'],
    ['cancellation', 'Cancellation'],
]);

it('404s an unknown legal page', function () {
    $this->get('/legal/anything')->assertNotFound();
});

it('shows the stuck in the sand 404 page', function () {
    $this->get('/no-such-page')
        ->assertNotFound()
        ->assertSee('stuck in the sand')
        ->assertSee(route('home'), false);
});
