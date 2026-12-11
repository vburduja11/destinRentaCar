<?php

use App\Domain\Payments\FakePaymentGateway;
use App\Domain\Payments\PaymentGateway;
use App\Livewire\Booking\BookingFlow;
use App\Models\Payment;
use App\Models\Reservation;
use App\Support\Money;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/* Booking steps 6 (payment) and 8 (confirmation), Figma 316:1436, 316:1677, 316:1961. */

beforeEach(fn () => paymentsWorld($this));

function reviewed(): Testable
{
    return Livewire::withQueryParams(['pickup' => '2027-06-11T10:00', 'return' => '2027-06-14T10:00', 'pickup_place' => 'office', 'return_place' => 'office'])
        ->test(BookingFlow::class)
        ->call('select', 'ford-mustang')->call('next')
        ->set('renter', ['name' => 'Jordan A. Reyes', 'email' => 'jordan.reyes@example.com', 'phone' => '(850) 555-0142', 'dob' => '1990-04-02', 'address' => '1 Example St, Destin, FL', 'city' => 'Destin', 'homeState' => 'Florida, USA', 'zip' => '32541', 'insurer' => '', 'policy' => '', 'insuranceExpires' => '2030-01-01'])
        ->set('license', ['number' => 'D000-0000-0000', 'state' => 'FL', 'issued' => '2020-01-01', 'expires' => '2030-01-01'])
        ->set('consent', true)->photo('licensePhoto')->photo('insurancePhoto', 'insurance.png')
        ->call('next')
        ->set('agree', ['terms' => true, 'card' => true, 'same' => true]);
}

it('opens the payment step with the Stripe Payment Element for the full total', function () {
    reviewed()->call('pay')
        ->assertSet('step', 'payment')
        ->assertSee('Pay for your rental')
        ->assertSee('Secured by Stripe')
        ->assertSee('Security deposit, separate from what you pay now')
        ->assertSeeHtml('data-stripe-key="pk_test_fake"')
        ->assertSeeHtml('data-client-secret="'.Payment::sole()->stripe_payment_intent_id)
        ->assertSee('Pay '.Money::format(Payment::sole()->amount_cents).' now');
});

it('sends the renter to the signed confirmation once the server sees the money', function () {
    $c = reviewed()->call('pay');
    /** @var FakePaymentGateway $gateway */
    $gateway = app(PaymentGateway::class);
    $gateway->pay(Payment::sole()->stripe_payment_intent_id);

    $c->call('paid')->assertRedirectContains('/booking/DRC-10001/confirmed');

    expect(Reservation::sole()->number)->toBe('DRC-10001');
});

it('does not move on when the browser says paid but Stripe does not', function () {
    reviewed()->call('pay')->call('paid')
        ->assertSet('step', 'payment')
        ->assertHasErrors('payment')
        ->assertNoRedirect();

    expect(Reservation::count())->toBe(0);
});

it('finishes a bank-check redirect on the return page', function () {
    reviewed()->call('pay');
    $intent = Payment::sole()->stripe_payment_intent_id;
    app(PaymentGateway::class)->pay($intent);

    $this->get('/book/return?payment_intent='.$intent)->assertRedirectContains('/booking/DRC-10001/confirmed');
});

it('sends an unknown or unpaid return back to the booking with a message', function () {
    $this->get('/book/return?payment_intent=pi_nope')->assertRedirect(route('book'));
});

it('shows the confirmation only on a signed link', function () {
    reviewed()->call('pay');
    app(PaymentGateway::class)->pay(Payment::sole()->stripe_payment_intent_id);
    $this->get('/book/return?payment_intent='.Payment::sole()->stripe_payment_intent_id);

    $this->get('/booking/DRC-10001/confirmed')->assertForbidden();

    $this->get(URL::signedRoute('booking.confirmed', 'DRC-10001'))
        ->assertOk()
        ->assertSee('See you on the Emerald Coast')
        ->assertSee('DRC-10001')
        ->assertSee('Confirmed')
        ->assertSee('Ford Mustang or Similar')
        ->assertSee('Visa ending 4242')
        ->assertSee('What to bring')
        ->assertSee('Pickup instructions')
        ->assertDontSee('D000-0000-0000');
});

it('offers the trip as a calendar file', function () {
    reviewed()->call('pay');
    app(PaymentGateway::class)->pay(Payment::sole()->stripe_payment_intent_id);
    $this->get('/book/return?payment_intent='.Payment::sole()->stripe_payment_intent_id);

    $this->get(URL::signedRoute('booking.calendar', 'DRC-10001'))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
        ->assertSee('BEGIN:VEVENT', false)
        ->assertSee('DTSTART:20270611T150000Z', false)
        ->assertSee('Pickup: DRC-10001', false);
});
