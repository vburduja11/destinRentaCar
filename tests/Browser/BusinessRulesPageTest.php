<?php

use App\Domain\Settings\Policy;

beforeEach(fn () => seedSettings());

it('lets the owner approve rule 1 on desktop (1440) with no console errors', function () {
    $this->actingAs(owner());

    $page = visit('/admin/settings/business-rules')->resize(1440, 1024);

    $page->assertSee('How old must the main driver be?')
        ->assertDontSee('of 27 approved')
        ->click('@approve')
        ->assertSee('Do drivers under 25 pay extra or have limits?')
        ->assertNoJavaScriptErrors()
        ->assertNoConsoleLogs();

    expect(app(Policy::class)->isApproved('drivers.min_age'))->toBeTrue();
});

it('lets a manager pick "Other" and save a draft on the iPad (1180)', function () {
    $this->actingAs(manager(['name' => 'Casey Lin']));

    $page = visit('/admin/settings/business-rules')->resize(1180, 820);

    $page->assertDontSee('Approve (Owner)')
        ->click('@other-0')
        ->type('@other-input-0', '24')
        ->click('@save-draft')
        ->assertSee('Draft saved by Casey Lin (Manager)')
        ->assertNoJavaScriptErrors();

    expect(app(Policy::class)->get('drivers.min_age'))->toBe(24);
});
