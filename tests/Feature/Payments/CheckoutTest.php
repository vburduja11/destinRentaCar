<?php

use App\Domain\Payments\Checkout;
use App\Domain\Payments\FakePaymentGateway;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentRecorder;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\Renter;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationHold;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/* Phase 6: paying for a held car. The hold becomes a reservation only once Stripe says the money is in. */

beforeEach(function () {
    paymentsWorld($this);
    $this->renter = new Renter('Jordan A. Reyes', 'Jordan.Reyes@example.com', '(555) 010-0142');
});

function gateway(): FakePaymentGateway
{
    return app(PaymentGateway::class);
}

it('starts checkout: customer, booking number, and a card-saving payment intent for the full total', function () {
    $hold = holdFor($this);

    $intent = app(Checkout::class)->start($hold, $this->renter);

    $hold->refresh();
    $payment = Payment::sole();
    $customer = Customer::sole();

    expect($hold->booking_number)->toBe('DRC-10001')
        ->and($customer->email)->toBe('jordan.reyes@example.com')
        ->and($customer->stripe_customer_id)->toStartWith('cus_fake_')
        ->and($intent->amountCents)->toBe($hold->total_cents)
        ->and($intent->clientSecret)->not->toBeNull()
        ->and($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->stripe_payment_intent_id)->toBe($intent->id)
        ->and($payment->amount_cents)->toBe($hold->total_cents)
        ->and($payment->idempotency_key)->toBe('res:DRC-10001:booking:1:'.$hold->token)
        ->and(gateway()->requests[$payment->idempotency_key])->toMatchArray([
            'customer' => $customer->stripe_customer_id,
            'save_card' => true,
            'manual_capture' => false,
            'metadata' => ['booking_number' => 'DRC-10001', 'purpose' => 'booking', 'environment' => 'testing'],
        ]);
});

it('never reuses an idempotency key after the database starts over (numbers restart, holds do not)', function () {
    $first = holdFor($this);
    app(Checkout::class)->start($first, $this->renter);
    $keys = [Payment::sole()->idempotency_key, array_key_first(gateway()->customers)];

    // A fresh database hands out DRC-10001 and customer #1 again; the keys must still differ.
    Payment::query()->delete();
    $first->delete();
    Customer::query()->delete();
    DB::table('sequences')->delete();
    $this->travel(1)->seconds();
    app(Checkout::class)->start(holdFor($this), $this->renter);

    expect(Payment::sole()->idempotency_key)->not->toBe($keys[0])
        ->and(array_keys(gateway()->customers))->toHaveCount(2);
});

it('reuses the same intent when the renter presses pay twice', function () {
    $hold = holdFor($this);

    $a = app(Checkout::class)->start($hold, $this->renter);
    $b = app(Checkout::class)->start($hold->fresh(), $this->renter);

    expect($a->id)->toBe($b->id)
        ->and(Payment::count())->toBe(1)
        ->and(Customer::count())->toBe(1)
        ->and(gateway()->created)->toHaveCount(1);
});

it('keeps one customer per email address', function () {
    app(Checkout::class)->start(holdFor($this), $this->renter);
    app(Checkout::class)->start(holdFor($this, '2027-07-01 10:00', '2027-07-03 10:00'), new Renter('Jordan A. Reyes', 'jordan.reyes@example.com', '(555) 010-0142'));

    expect(Customer::count())->toBe(1)->and(Payment::count())->toBe(2);
});

it('turns the hold into a confirmed booking once the card is paid, keeping no card number', function () {
    $hold = holdFor($this, addons: [$this->cooler->id => 1]);
    $intent = app(Checkout::class)->start($hold, $this->renter);
    gateway()->pay($intent->id);

    $reservation = app(PaymentRecorder::class)->succeeded(gateway()->retrievePaymentIntent($intent->id));

    $payment = Payment::sole();
    expect($reservation)->toBeInstanceOf(Reservation::class)
        ->and($reservation->number)->toBe('DRC-10001')
        ->and($reservation->status)->toBe(ReservationStatus::Confirmed)
        ->and($reservation->customer->email)->toBe('jordan.reyes@example.com')
        ->and($reservation->total_cents)->toBe($hold->total_cents)
        ->and($reservation->pickup_at->equalTo($hold->pickup_at))->toBeTrue()
        ->and($reservation->addons()->sole()->addon_id)->toBe($this->cooler->id)
        ->and($reservation->addons()->sole()->amount_cents)->toBe(3 * 1000)
        ->and($reservation->balanceCents())->toBe(0)
        ->and($hold->fresh()->converted_at)->not->toBeNull()
        ->and($payment->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->reservation_id)->toBe($reservation->id)
        ->and($payment->card_brand)->toBe('visa')
        ->and($payment->card_last4)->toBe('4242')
        ->and($payment->card_funding)->toBe('credit')
        ->and($payment->paid_at)->not->toBeNull()
        ->and(Schema::hasColumn('payments', 'card_number'))->toBeFalse();
});

it('confirms only once when the return page and the webhook both arrive', function () {
    $intent = app(Checkout::class)->start(holdFor($this), $this->renter);
    gateway()->pay($intent->id);
    $paid = gateway()->retrievePaymentIntent($intent->id);

    $a = app(PaymentRecorder::class)->succeeded($paid);
    $b = app(PaymentRecorder::class)->succeeded($paid);

    expect($a->id)->toBe($b->id)->and(Reservation::count())->toBe(1);
});

it('never confirms from an intent that is not paid', function () {
    $intent = app(Checkout::class)->start(holdFor($this), $this->renter);

    expect(app(PaymentRecorder::class)->succeeded(gateway()->retrievePaymentIntent($intent->id)))->toBeNull()
        ->and(Reservation::count())->toBe(0)
        ->and(Payment::sole()->status)->toBe(PaymentStatus::Pending);
});

it('still books a car paid just after the hold ran out when the car is still free', function () {
    $hold = holdFor($this);
    $intent = app(Checkout::class)->start($hold, $this->renter);
    $this->travel(20)->minutes();
    gateway()->pay($intent->id);

    $reservation = app(PaymentRecorder::class)->succeeded(gateway()->retrievePaymentIntent($intent->id));

    expect($reservation?->status)->toBe(ReservationStatus::Confirmed);
});

it('flags the payment for a refund when the hold ran out and the car was taken', function () {
    $hold = holdFor($this);
    $intent = app(Checkout::class)->start($hold, $this->renter);
    $this->travel(20)->minutes();
    Reservation::factory()->create(['vehicle_class_id' => $hold->vehicle_class_id, 'pickup_at' => $hold->pickup_at, 'return_at' => $hold->return_at]);
    gateway()->pay($intent->id);

    $reservation = app(PaymentRecorder::class)->succeeded(gateway()->retrievePaymentIntent($intent->id));

    expect($reservation)->toBeNull()
        ->and(Payment::sole()->status)->toBe(PaymentStatus::Succeeded)
        ->and(Payment::sole()->needs_refund)->toBeTrue()
        ->and(Reservation::count())->toBe(1);
});

it('records a declined card on the payment and keeps the hold', function () {
    $hold = holdFor($this);
    $intent = app(Checkout::class)->start($hold, $this->renter);
    gateway()->decline($intent->id);

    app(PaymentRecorder::class)->failed(gateway()->retrievePaymentIntent($intent->id));

    expect(Payment::sole()->status)->toBe(PaymentStatus::Failed)
        ->and(Payment::sole()->failure_code)->toBe('card_declined')
        ->and(ReservationHold::active()->count())->toBe(1);
});

// fix/input-validation: the name on the card should be the renter or a driver. A different name is flagged for staff,
// never blocked, and the name itself is not stored (only Stripe IDs, brand, last 4, expiry and funding).
it('flags the booking for staff when the name on the card is someone else', function (?string $holder, ?array $flags) {
    $intent = app(Checkout::class)->start(holdFor($this), $this->renter);
    gateway()->pay($intent->id, holder: $holder);

    $reservation = app(PaymentRecorder::class)->succeeded(gateway()->retrievePaymentIntent($intent->id));

    expect($reservation->fresh()->review_flags)->toBe($flags)
        ->and(Schema::hasColumn('payments', 'card_holder'))->toBeFalse();
})->with([
    'the renter' => ['JORDAN REYES', null],
    'no name given' => [null, null],
    'someone else' => ['Sam R. Ortiz', ['card_name']],
]);
