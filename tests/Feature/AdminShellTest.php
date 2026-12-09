<?php

/*
 * Admin shell from Figma (Admin sidebar 375:891, Admin top bar 375:1286, frame A14 397:4710).
 */

beforeEach(fn () => seedSettings());

it('shows the Destin brand, the Admin tag and the Figma nav groups in order', function () {
    $this->actingAs(owner())->get('/admin')
        ->assertOk()
        ->assertSee('images/logo-mark.svg', false)
        ->assertSee('data-testid="admin-tag"', false)
        ->assertSeeInOrder(['Operations', 'Dashboard', 'Money', 'Settings']);
});

it('shows the signed-in card with name, initials, role and a sign-out form', function () {
    $this->actingAs(manager(['name' => 'Sam R. Ortiz']))->get('/admin')
        ->assertOk()
        ->assertSeeInOrder(['SO', 'Sam R. Ortiz', 'Manager'])
        ->assertSee(filament()->getLogoutUrl(), false);
});

it('shows the Figma top bar: search, notifications and New booking', function () {
    $this->actingAs(owner())->get('/admin')
        ->assertOk()
        ->assertSee('Search booking #, name, phone, plate, Stripe ID')
        ->assertSee('aria-label="Notifications"', false)
        ->assertSee('New booking');
});

it('drops the stock Filament chrome and widgets', function () {
    $this->actingAs(owner())->get('/admin')
        ->assertOk()
        ->assertDontSee('fi-topbar-ctn', false)
        ->assertDontSee('filamentphp.com', false)
        ->assertDontSee('fi-user-menu', false);
});

it('marks Settings active with the brand icon on settings pages', function () {
    $this->actingAs(owner())->get('/admin/settings/business-rules')
        ->assertOk()
        ->assertSee('#007A66', false);
});

it('hides Settings from counter staff', function () {
    $this->actingAs(counterStaff())->get('/admin')
        ->assertOk()
        ->assertDontSee('/admin/settings', false);
});

it('keeps Figma asset URLs out of the code', function () {
    $hits = collect(File::allFiles(resource_path('views')))
        ->filter(fn ($f) => str_contains($f->getContents(), 'figma.com/api'));

    expect($hits)->toBeEmpty();
});
