<?php

/*
 * The Figma shell must not break Filament: notifications, forms, Livewire,
 * the mobile drawer and sign-out all keep working through it.
 */

beforeEach(fn () => seedSettings());

it('shows Filament notifications through the shell on desktop (1440)', function () {
    $this->actingAs(manager(['name' => 'Sam R. Ortiz']));

    visit('/admin/settings/business-rules')->resize(1440, 1024)
        ->assertAttribute('#drc-global-search', 'placeholder', 'Search booking #, name, phone, plate, Stripe ID')
        ->assertSee('Sam R. Ortiz')
        ->click('@save-draft')
        ->assertSee('Rule 1 saved')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();
});

it('saves a Filament form inside the shell', function () {
    $this->actingAs(owner());

    visit('/admin/settings/business-details')->resize(1440, 1024)
        ->click('Save business details')
        ->assertSee('Business details saved')
        ->assertNoJavaScriptErrors();
});

it('opens the Filament drawer from the Figma menu button on a phone (390)', function () {
    $this->actingAs(owner());

    visit('/admin')->resize(390, 844)
        ->assertDontSee('Business details')
        ->click('@open-menu')
        ->click('Settings')
        ->assertPathBeginsWith('/admin/settings')
        ->assertSee('Legal company name')
        ->assertNoJavaScriptErrors();
});

it('signs out from the signed-in card back to the Filament login', function () {
    $this->actingAs(owner());

    visit('/admin')->resize(1440, 1024)
        ->click('@user-menu')
        ->click('@sign-out')
        ->assertPathIs('/admin/login')
        ->assertSourceHas('images/logo-mark.svg')
        ->assertNoJavaScriptErrors();
});
