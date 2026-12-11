<?php

use App\Domain\Agency\Redirects as RedirectStore;
use App\Filament\Clusters\Agency\Pages\NotFoundLog;
use App\Filament\Clusters\Agency\Pages\Redirects;
use App\Models\NotFoundHit;
use App\Models\Redirect;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* SEO phase 2 · Agency › Redirects and the 404 log. */

beforeEach(fn () => seedSettings());

it('sends an old path on with a 301 or 302, keeps the query string and counts the hits', function () {
    app(RedirectStore::class)->save('/old-suv-page', '/cars/suv-rental', 301);
    app(RedirectStore::class)->save('/summer-deal', 'https://www.example.org/deal', 302);

    $this->get('/Old-SUV-Page/?utm_source=x')->assertStatus(301)->assertRedirect(url('/cars/suv-rental').'?utm_source=x');
    $this->get('/summer-deal')->assertStatus(302)->assertRedirect('https://www.example.org/deal');

    expect(Redirect::firstWhere('from_path', '/old-suv-page')->hits)->toBe(1);
});

it('refuses loops and moving the home page', function () {
    app(RedirectStore::class)->save('/a', '/b', 301);

    expect(fn () => app(RedirectStore::class)->save('/b', '/a', 301))->toThrow(ValidationException::class)
        ->and(fn () => app(RedirectStore::class)->save('/', '/cars', 301))->toThrow(ValidationException::class)
        ->and(fn () => app(RedirectStore::class)->save('/c', '/c', 301))->toThrow(ValidationException::class);
});

it('logs public 404s (not the admin, assets or probes) and turns one into a redirect', function () {
    $this->get('/old-page-from-2019')->assertNotFound();
    $this->get('/old-page-from-2019')->assertNotFound();
    $this->get('/cars/no-such-car')->assertNotFound();
    $this->get('/wp-login.php')->assertNotFound();
    $this->get('/build/missing.js')->assertNotFound();

    expect(NotFoundHit::pluck('hits', 'path')->all())->toBe(['/old-page-from-2019' => 2, '/cars/no-such-car' => 1]);

    $this->actingAs(agency());
    Livewire::test(NotFoundLog::class)->assertSee('/old-page-from-2019')->assertSee('Create redirect');
    Livewire::test(Redirects::class, ['from' => '/old-page-from-2019'])
        ->assertSet('from', '/old-page-from-2019')
        ->set('to', '/cars')->call('save')->assertHasNoErrors();

    expect(NotFoundHit::where('path', '/old-page-from-2019')->exists())->toBeFalse();
    $this->get('/old-page-from-2019')->assertRedirect(url('/cars'));
});
