<?php

use App\Domain\Settings\BusinessIdentity;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Route;

/*
| Error pages (Figma "Website — Error pages", owner request Dec 10): each status has its own car scene
| with one tap/keyboard interaction, the same shell as the site, and works even when the database is down.
*/

beforeEach(function () {
    seedSettings();
    config(['app.debug' => false]);
    foreach ([403, 419, 500, 503] as $code) {
        Route::get("/_error/{$code}", fn () => abort($code))->middleware('web');
    }
    Route::get('/_error/429', fn () => throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => 42]))->middleware('web');
});

dataset('pages', [
    '404' => ['/no-such-page', 404, 'We got stuck in the sand.', 'Push the car'],
    '403' => ['/_error/403', 403, 'This road is closed.', 'Honk the horn'],
    '419' => ['/_error/419', 419, 'The meter ran out.', 'Add a coin to the meter'],
    '429' => ['/_error/429', 429, 'Bit of a traffic jam.', 'Watch the traffic light'],
    '500' => ['/_error/500', 500, 'Engine trouble on our side.', 'Tighten things up with the wrench'],
    '503' => ['/_error/503', 503, 'Quick pit stop.', 'Raise the lift'],
]);

it('shows each error with its own scene, one heading, a way home and a live region', function (string $url, int $status, string $heading, string $action) {
    $html = $this->get($url)->assertStatus($status)
        ->assertSee($heading)
        ->assertSee('Error '.$status)
        ->assertSee('aria-label="'.$action.'"', false)
        ->assertSee('aria-live="polite"', false)
        ->assertSee('data-error-scene="'.$status.'"', false)
        ->assertSee(route('home'), false)
        ->assertSee(route('book'), false)
        ->assertSee(route('faq'), false)
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->getContent();

    expect(substr_count($html, '<h1'))->toBe(1);
})->with('pages');

it('counts down from the Retry-After header on the 429 page', function () {
    $this->get('/_error/429')->assertStatus(429)
        ->assertSee('data-retry-after="42"', false)
        ->assertSee('Green light in 0:42');
});

it('sends an expired page back to where the visitor came from, freshly loaded', function () {
    $this->from(route('faq'))->get('/_error/419')->assertStatus(419)
        ->assertSee('href="'.route('faq').'"', false)
        ->assertSee('Refresh the page');
});

it('still shows the 500 and 503 pages when the database is unavailable', function (string $url, int $status, string $heading) {
    app()->bind(BusinessIdentity::class, fn () => throw new RuntimeException('SQLSTATE[HY000] [2002] Connection refused'));

    $this->get($url)->assertStatus($status)->assertSee($heading)->assertDontSee('SQLSTATE');
})->with([
    '500' => ['/_error/500', 500, 'Engine trouble on our side.'],
    '503' => ['/_error/503', 503, 'Quick pit stop.'],
]);

it('shows the business phone so people can call', function () {
    setPolicy('business.phone', '(555) 555-0142');

    $this->get('/no-such-page')->assertSee('Call or text (555) 555-0142');
});
