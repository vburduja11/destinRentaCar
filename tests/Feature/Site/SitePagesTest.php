<?php

beforeEach(function () {
    seedSettings();
    setPolicy('business.phone', '(555) 010-0199');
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
