<?php

use App\Domain\Deposits\Refunds;
use App\Domain\Deposits\RefundStatus;
use App\Models\Payment;
use App\Models\StripeEvent;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Validation\ValidationException;

/* Spec §10: refunds full or part, reason required; balance = total − payments + refunds everywhere. */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo(LocalTime::toUtc('2027-06-11 09:00'));
    $this->reservation = bookingWithSavedCard($this);
    $this->payment = $this->reservation->payments()->sole();
    $this->refunds = app(Refunds::class);
});

it('refunds part of a payment with a reason and keeps the balance at zero', function () {
    $refund = $this->refunds->refund($this->payment, 5000, 'Returned a day early', manager());

    expect($refund->status)->toBe(RefundStatus::Succeeded)
        ->and($refund->stripe_refund_id)->toStartWith('re_fake_')
        ->and($this->gateway->requests[$refund->idempotency_key])->toMatchArray(['amount' => 5000, 'payment_intent' => $this->payment->stripe_payment_intent_id])
        ->and($this->refunds->refundable($this->payment))->toBe(32250 - 5000)
        ->and($this->reservation->fresh()->balanceCents())->toBe(0)
        ->and($this->reservation->lines()->sole()->amount_cents)->toBe(-5000);
});

it('needs a reason and refuses more than is left', function () {
    expect(fn () => $this->refunds->refund($this->payment, 5000, '', manager()))->toThrow(ValidationException::class, 'Write why')
        ->and(fn () => $this->refunds->refund($this->payment, 32251, 'Too much', manager()))->toThrow(ValidationException::class, 'up to $322.50');
});

it('clears "refund to send" once a payment that could not be booked is fully refunded', function () {
    $orphan = Payment::create(['purpose' => 'booking', 'method' => 'card', 'status' => 'succeeded', 'amount_cents' => 41280,
        'stripe_payment_intent_id' => 'pi_fake_orphan', 'needs_refund' => true, 'paid_at' => now()]);
    $this->gateway->seedHold('pi_fake_orphan', 41280);

    $this->refunds->refund($orphan, 41280, 'Paid after the hold ended and the car was taken', manager());

    expect($orphan->fresh()->needs_refund)->toBeFalse();
});

it('follows Stripe when a refund fails later, and the balance comes back', function () {
    config(['services.stripe.webhook_secret' => 'whsec_test_secret']);
    $refund = $this->refunds->refund($this->payment, 5000, 'Goodwill', manager());
    $this->gateway->settleRefund($refund->stripe_refund_id, 'failed', 'expired_or_canceled_card');

    $payload = json_encode(['id' => 'evt_refund_failed', 'type' => 'refund.failed', 'data' => ['object' => ['id' => $refund->stripe_refund_id]]]);
    $this->call('POST', '/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => stripeSignature($payload), 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();

    expect($refund->fresh()->status)->toBe(RefundStatus::Failed)
        ->and($refund->fresh()->failure_reason)->toBe('expired_or_canceled_card')
        ->and(StripeEvent::firstWhere('stripe_id', 'evt_refund_failed')->processed_at)->not->toBeNull()
        ->and($this->reservation->fresh()->balanceCents())->toBe(0); // the refund no longer counts, and its price cut is taken back
});
