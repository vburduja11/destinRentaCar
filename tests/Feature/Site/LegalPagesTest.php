<?php

use App\Models\AgreementTemplate;

/* /legal/terms, /legal/cancellation and /legal/privacy (owner, Dec 10): terms word for word from the paper form. */

beforeEach(fn () => seedSettings());

it('shows the paper-form terms on /legal/terms with the rule values filled in, without a new agreement version', function () {
    setPolicy('drivers.min_age', 21);
    setPolicy('trip.max_days', 30);

    $this->get('/legal/terms')->assertOk()
        ->assertSee('Rentor hereby rents to the Rentee')
        ->assertSee('qualified licensed drivers at least 21 years old')
        ->assertSee('THIS AGREEMENT SHOULD NOT EXCEED 30 days.')
        ->assertSee('Attention law enforcement')
        ->assertDontSee('{min_age}')
        ->assertDontSee('Maryland')
        ->assertDontSee('This page is being prepared');

    expect(AgreementTemplate::count())->toBe(1);
});

it('builds /legal/cancellation from the cancellation rules', function () {
    setPolicy('booking.free_cancellation_hours', 48);
    setPolicy('booking.late_cancellation_refund_bps', 5000);
    setPolicy('booking.no_show_refund_bps', 0);
    setPolicy('money.driver_rejected_refund', 'full');

    $this->get('/legal/cancellation')->assertOk()
        ->assertSee('up to 48 hours before pickup')
        ->assertSee('50% of what you paid')
        ->assertSee('No refund for a no-show')
        ->assertSee('Manage My Booking')
        ->assertSee('full refund')
        ->assertDontSee('This page is being prepared');
});

it('asks people to call when the cancellation rules are not set', function () {
    setPolicy('booking.free_cancellation_hours', null);
    setPolicy('booking.late_cancellation_refund_bps', null);

    $this->get('/legal/cancellation')->assertOk()->assertSee('Call or text us')->assertDontSee('% of what you paid');
});

it('says on /legal/privacy what we keep, why and for how long', function () {
    setPolicy('drivers.license_retention_days', 30);

    $this->get('/legal/privacy')->assertOk()
        ->assertSee('Stripe')
        ->assertSee('last 4 digits')
        ->assertSee('encrypted')
        ->assertSee('30 days')
        ->assertSee('only after you accept cookies')
        ->assertSee('never sell')
        ->assertDontSee('This page is being prepared');
});
