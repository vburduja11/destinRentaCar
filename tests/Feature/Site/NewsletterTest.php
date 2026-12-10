<?php

use App\Filament\Pages\NewsletterSubscribers;
use App\Mail\NewsletterConfirm;
use App\Models\NewsletterSubscriber;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

/* Footer newsletter signup (Figma "Site footer · Compact" 561:1486, page 3:2): double opt-in by email, one-click unsubscribe. */

beforeEach(function () {
    Mail::fake();
    seedSettings();
    (new FleetCatalogSeeder)->run();
});

it('shows the signup in the footer on every page size, with a labelled email field', function (string $path) {
    $html = $this->get($path)->assertOk()->getContent();

    expect(substr_count($html, 'data-newsletter'))->toBe(1) // one compact form in the footer, on every screen size
        ->and($html)->toContain('Subscribe for our latest updates and news.')
        ->toContain('<label for="newsletter-email"')
        ->toContain('placeholder="Type your email"')
        ->toContain('aria-label="Subscribe"')
        ->toContain('autocomplete="email"')
        ->toContain('action="'.route('newsletter.subscribe').'"');
})->with(['/', '/cars/suv-rental', '/faq']);

it('saves a pending subscriber and emails a confirmation link', function () {
    $this->from('/faq')->post(route('newsletter.subscribe'), ['email' => '  Jordan.Reyes@Example.com '])
        ->assertRedirect('/faq#newsletter')
        ->assertSessionHas('newsletter', 'sent');

    $sub = NewsletterSubscriber::sole();
    expect($sub->email)->toBe('jordan.reyes@example.com')
        ->and($sub->confirmed_at)->toBeNull()
        ->and($sub->source)->toBe('/faq');
    Mail::assertQueued(NewsletterConfirm::class, fn ($m) => $m->hasTo('jordan.reyes@example.com') && str_contains($m->confirmUrl, '/newsletter/confirm/'));

    $this->get('/faq')->assertSee('Almost done. Check your inbox and tap the link to confirm.');
});

it('explains a bad email address next to the field', function () {
    $this->from('/faq')->post(route('newsletter.subscribe'), ['email' => 'jordan.reyes@example'])
        ->assertRedirect('/faq#newsletter')
        ->assertSessionHasErrors(['email' => 'Enter a full email address, like name@example.com.'], null, 'newsletter');
    expect(NewsletterSubscriber::count())->toBe(0);
    Mail::assertNothingQueued();
});

it('confirms with the signed link and refuses a tampered one', function () {
    $this->post(route('newsletter.subscribe'), ['email' => 'sam.ortiz@example.com']);
    $sub = NewsletterSubscriber::sole();

    $this->get(URL::signedRoute('newsletter.confirm', $sub->token).'x')->assertForbidden();
    expect($sub->fresh()->confirmed_at)->toBeNull();

    $this->get(URL::signedRoute('newsletter.confirm', $sub->token))->assertOk()->assertSee("You're subscribed");
    expect($sub->fresh()->confirmed_at)->not->toBeNull();
});

it('unsubscribes in one click', function () {
    $sub = NewsletterSubscriber::create(['email' => 'sam.ortiz@example.com', 'confirmed_at' => now()]);

    $this->get(URL::signedRoute('newsletter.unsubscribe', $sub->token))->assertOk()->assertSee('You are unsubscribed');
    expect($sub->fresh()->unsubscribed_at)->not->toBeNull()
        ->and($sub->fresh()->isActive())->toBeFalse();
});

it('never duplicates or reveals who is subscribed, and does not re-send to a confirmed address', function () {
    NewsletterSubscriber::create(['email' => 'sam.ortiz@example.com', 'confirmed_at' => now()]);

    $this->post(route('newsletter.subscribe'), ['email' => 'sam.ortiz@example.com'])->assertSessionHas('newsletter', 'sent');

    expect(NewsletterSubscriber::count())->toBe(1);
    Mail::assertNothingQueued();
});

it('lets someone who unsubscribed sign up again, with a fresh confirmation', function () {
    NewsletterSubscriber::create(['email' => 'sam.ortiz@example.com', 'confirmed_at' => now(), 'unsubscribed_at' => now()]);

    $this->post(route('newsletter.subscribe'), ['email' => 'sam.ortiz@example.com']);

    $sub = NewsletterSubscriber::sole();
    expect($sub->unsubscribed_at)->toBeNull()->and($sub->confirmed_at)->toBeNull();
    Mail::assertQueued(NewsletterConfirm::class);
});

it('quietly ignores bots that fill the hidden field', function () {
    $this->post(route('newsletter.subscribe'), ['email' => 'bot@example.com', 'website' => 'http://spam.example'])
        ->assertSessionHas('newsletter', 'sent');
    expect(NewsletterSubscriber::count())->toBe(0);
});

it('keeps the confirm and unsubscribe links out of search', function () {
    expect($this->get('/robots.txt')->getContent())->toContain('Disallow: /newsletter/');
});

it('lists subscribers for owners and managers, with a CSV of confirmed addresses', function () {
    NewsletterSubscriber::create(['email' => 'jordan.reyes@example.com', 'confirmed_at' => now()]);
    NewsletterSubscriber::create(['email' => 'sam.ortiz@example.com']);
    NewsletterSubscriber::create(['email' => 'gone@example.com', 'confirmed_at' => now(), 'unsubscribed_at' => now()]);

    Livewire::actingAs(owner())->test(NewsletterSubscribers::class)
        ->assertOk()->assertSee('jordan.reyes@example.com')->assertSee('Confirmed')->assertSee('Waiting for confirmation')->assertSee('Unsubscribed');

    $csv = $this->actingAs(manager())->get(route('admin.newsletter.csv'))->assertOk()->streamedContent();
    expect($csv)->toContain('jordan.reyes@example.com')->not->toContain('sam.ortiz@example.com')->not->toContain('gone@example.com');

    $this->actingAs(counterStaff())->get(NewsletterSubscribers::getUrl())->assertForbidden();
    $this->actingAs(counterStaff())->get(route('admin.newsletter.csv'))->assertForbidden();
});
