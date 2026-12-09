<?php

use App\Domain\Payments\Checkout;
use App\Domain\Payments\FakePaymentGateway;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\Renter;
use App\Domain\Reservations\ReservationStatus;
use App\Jobs\ProcessStripeEvent;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\StripeEvent;
use Illuminate\Support\Facades\Queue;

/* POST /stripe/webhook: signature checked, every event saved once, handled by a queued job. */

beforeEach(fn () => paymentsWorld($this));

function stripeEvent(string $id, string $type, string $intentId): string
{
    return json_encode(['id' => $id, 'object' => 'event', 'type' => $type, 'data' => ['object' => ['id' => $intentId, 'object' => 'payment_intent']]], JSON_THROW_ON_ERROR);
}

function postWebhook(object $test, string $payload, ?string $signature = null)
{
    return $test->call('POST', '/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signature ?? stripeSignature($payload)], $payload);
}

function startPaid(object $test): string
{
    $intent = app(Checkout::class)->start(holdFor($test), new Renter('Sam R. Ortiz', 'sam.ortiz@example.com', '(555) 010-0199'));
    /** @var FakePaymentGateway $gateway */
    $gateway = app(PaymentGateway::class);
    $gateway->pay($intent->id);

    return $intent->id;
}

it('refuses a webhook with a bad signature, without CSRF getting in the way', function () {
    $payload = stripeEvent('evt_1', 'payment_intent.succeeded', 'pi_x');

    postWebhook($this, $payload, stripeSignature($payload, 'whsec_wrong'))->assertStatus(400);

    expect(StripeEvent::count())->toBe(0);
});

it('confirms a paid booking from payment_intent.succeeded', function () {
    $intentId = startPaid($this);

    postWebhook($this, stripeEvent('evt_paid', 'payment_intent.succeeded', $intentId))->assertOk();

    expect(Reservation::sole()->status)->toBe(ReservationStatus::Confirmed)
        ->and(Payment::sole()->status)->toBe(PaymentStatus::Succeeded)
        ->and(StripeEvent::sole()->processed_at)->not->toBeNull();
});

it('trusts Stripe, not the event body: an unpaid intent stays unpaid', function () {
    $intent = app(Checkout::class)->start(holdFor($this), new Renter('Sam R. Ortiz', 'sam.ortiz@example.com', null));

    postWebhook($this, stripeEvent('evt_fake', 'payment_intent.succeeded', $intent->id))->assertOk();

    expect(Reservation::count())->toBe(0)->and(Payment::sole()->status)->toBe(PaymentStatus::Pending);
});

it('saves each event once and ignores repeats', function () {
    $intentId = startPaid($this);
    $payload = stripeEvent('evt_twice', 'payment_intent.succeeded', $intentId);

    postWebhook($this, $payload)->assertOk();
    postWebhook($this, $payload)->assertOk();

    expect(StripeEvent::count())->toBe(1)->and(Reservation::count())->toBe(1);
});

it('queues the work instead of doing it in the request', function () {
    Queue::fake();

    postWebhook($this, stripeEvent('evt_q', 'charge.refunded', 'pi_x'))->assertOk();

    Queue::assertPushed(ProcessStripeEvent::class, fn ($job) => $job->eventId === StripeEvent::sole()->id);
});

it('records a failed card from payment_intent.payment_failed', function () {
    $intent = app(Checkout::class)->start(holdFor($this), new Renter('Sam R. Ortiz', 'sam.ortiz@example.com', null));
    app(PaymentGateway::class)->decline($intent->id);

    postWebhook($this, stripeEvent('evt_fail', 'payment_intent.payment_failed', $intent->id))->assertOk();

    expect(Payment::sole()->status)->toBe(PaymentStatus::Failed)->and(Payment::sole()->failure_code)->toBe('card_declined');
});

it('keeps events it does not handle yet, marked processed', function () {
    postWebhook($this, stripeEvent('evt_other', 'charge.dispute.created', 'pi_x'))->assertOk();

    expect(StripeEvent::sole())->type->toBe('charge.dispute.created')->processed_at->not->toBeNull();
});
