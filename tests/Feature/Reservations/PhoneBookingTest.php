<?php

use App\Domain\Agreements\AgreementStatus;
use App\Domain\Delivery\Place;
use App\Domain\Emails\EmailKind;
use App\Domain\Manage\ManageAccess;
use App\Domain\Manage\PayLinks;
use App\Domain\Payments\BalancePayments;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentRecorder;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\Renter;
use App\Domain\Reservations\BookingStatus;
use App\Domain\Reservations\PhoneBookings;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Reservations\TripRequest;
use App\Livewire\Manage\PayBalance;
use App\Mail\BookingEmail;
use App\Models\Location;
use App\Support\Money;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/* Phone bookings stay "Awaiting payment" until paid in full, by pay link or on the counter iPad. */

beforeEach(function () {
    paymentsWorld($this);
    Mail::fake();
    $this->gateway = app(PaymentGateway::class);
    $office = Place::location(Location::firstWhere('code', 'office'));
    $this->trip = TripRequest::fromLocal($this->mustang, '2027-06-11 10:00', '2027-06-14 10:00', $office, $office, [$this->cooler->id => 1]);
    $this->r = app(PhoneBookings::class)->book($this->trip, new Renter('Sam R. Ortiz', 'sam.ortiz@example.com', '(555) 555-0188'), manager());
});

it('keeps the car for a phone booking that is awaiting payment', function () {
    expect($this->r->status)->toBe(ReservationStatus::PendingPayment)
        ->and($this->r->source)->toBe('phone')
        ->and($this->r->number)->toStartWith('DRC-')
        ->and($this->r->total_cents)->toBeGreaterThan(0)
        ->and($this->r->addons()->count())->toBe(1)
        ->and($this->r->agreements()->sole()->status)->toBe(AgreementStatus::Waiting)
        ->and($this->r->customer->stripe_customer_id)->not->toBeNull()
        ->and(BookingStatus::for($this->r)->label)->toBe('Awaiting payment')
        ->and(app(BalancePayments::class)->owed($this->r))->toBe($this->r->total_cents);

    // The one car is taken now.
    expect(fn () => app(PhoneBookings::class)->book($this->trip, new Renter('Morgan Patel', 'morgan@example.com', '(555) 555-0101'), manager()))
        ->toThrow(ValidationException::class);
});

it('emails a pay link that opens the payment page', function () {
    $url = app(PayLinks::class)->send($this->r, manager());

    Mail::assertSent(BookingEmail::class, fn (BookingEmail $m) => $m->kind === EmailKind::PayLink && $m->hasTo('sam.ortiz@example.com') && str_contains((string) $m->message->buttonLabel, Money::format($this->r->total_cents)));
    $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);
    $this->get($path)->assertRedirect(route('manage.pay', $this->r->number));
});

it('confirms the booking once the balance is paid in full, once', function () {
    $intent = app(BalancePayments::class)->start($this->r);
    expect(app(BalancePayments::class)->start($this->r)->id)->toBe($intent->id);   // same intent while open

    $this->gateway->pay($intent->id);
    app(PaymentRecorder::class)->succeeded($this->gateway->retrievePaymentIntent($intent->id));
    app(PaymentRecorder::class)->succeeded($this->gateway->retrievePaymentIntent($intent->id));

    $r = $this->r->fresh();
    expect($r->status)->toBe(ReservationStatus::Confirmed)
        ->and(app(BalancePayments::class)->owed($r))->toBe(0)
        ->and($r->payments()->where('purpose', 'balance')->sole()->status)->toBe(PaymentStatus::Succeeded)
        ->and($r->payments()->where('purpose', 'balance')->sole()->card_last4)->toBe('4242');
});

it('lets the renter pay on the pay link page', function () {
    app(ManageAccess::class)->grant($this->r);
    $page = Livewire::test(PayBalance::class, ['number' => $this->r->number])
        ->assertSee('Pay for your booking')->assertSee('Pay '.Money::format($this->r->total_cents).' now');

    $this->gateway->pay($this->r->payments()->where('purpose', 'balance')->sole()->stripe_payment_intent_id);
    $page->call('paid')->assertRedirect(route('manage.dashboard', $this->r->number));

    expect($this->r->fresh()->status)->toBe(ReservationStatus::Confirmed);
});

it('says when nothing is owed', function () {
    expect(fn () => app(PayLinks::class)->send(managedBooking($this, '2027-07-01 10:00', '2027-07-03 10:00')))
        ->toThrow(ValidationException::class, 'Nothing is owed on this booking.');
});
