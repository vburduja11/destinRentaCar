<?php

use App\Domain\Agency\Actions\SaveSeoOverride;
use App\Filament\Clusters\Agency\Pages\PageSeo;
use App\Models\SeoOverride;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

/* SEO phase 2 · Agency › Page SEO: per-page overrides that fall back to the generated defaults. */

beforeEach(fn () => seedSettings());

it('uses the agency title, description, canonical, share image, H1 and intro on the page', function () {
    SeoOverride::create([
        'page_key' => 'faq', 'title' => 'Car Rental Questions, Answered · Destin', 'description' => 'Age, deposit, airports and more, answered by the Destin team.',
        'canonical' => 'https://www.example.org/faq', 'og_image' => 'images/og/home.jpg', 'h1' => 'Your rental questions',
        'intro' => 'Custom answer for the FAQ page written by the agency.',
    ]);

    $html = $this->get('/faq')->assertOk()->getContent();

    expect($html)->toContain('<title>Car Rental Questions, Answered · Destin</title>')
        ->toContain('content="Age, deposit, airports and more, answered by the Destin team."')
        ->toContain('<link rel="canonical" href="https://www.example.org/faq">')
        ->toContain(asset('images/og/home.jpg'))
        ->toContain('Your rental questions')->not->toContain('Questions? We have')
        ->toContain('Custom answer for the FAQ page written by the agency.');
});

it('falls back to the generated defaults for every empty field', function () {
    SeoOverride::create(['page_key' => 'faq', 'h1' => 'Only the heading changes']);

    $html = $this->get('/faq')->getContent();

    expect($html)->toContain('<title>Car Rental FAQ: Age, Deposit, Airports · Destin Rent A Car</title>')
        ->toContain('<link rel="canonical" href="'.route('faq').'">')
        ->toContain('Only the heading changes');
});

it('keeps a noindex page out of the sitemap and tells search engines', function () {
    SeoOverride::create(['page_key' => 'how-it-works', 'noindex' => true]);

    expect($this->get('/how-it-works')->getContent())->toContain('<meta name="robots" content="noindex, follow">')
        ->and($this->get('/sitemap.xml')->getContent())->not->toContain(route('how-it-works').'<');
});

it('saves from the admin with counters and a preview, and empty fields remove the override', function () {
    $this->actingAs(agency());

    Livewire::test(PageSeo::class)
        ->assertSee('Google preview')->assertSee('Car Rental in Destin &amp; Miramar Beach, FL · Destin Rent A Car', false)
        ->set('pageKey', 'delivery')
        ->set('form.title', str_repeat('x', 71))->call('save')->assertHasErrors('form.title')
        ->set('form.title', 'Delivery to VPS, ECP and DTS · Destin')
        ->set('form.canonical', 'not a url')->call('save')->assertHasErrors('form.canonical')
        ->set('form.canonical', null)->call('save')->assertHasNoErrors();

    expect(SeoOverride::firstWhere('page_key', 'delivery')->title)->toBe('Delivery to VPS, ECP and DTS · Destin');

    Livewire::test(PageSeo::class, ['pageKey' => 'delivery'])->call('resetPage');
    expect(SeoOverride::count())->toBe(0);
});

it('lets only the agency save an override', function () {
    app(SaveSeoOverride::class)->handle(owner(), 'home', ['title' => 'Nope']);
})->throws(AuthorizationException::class);
