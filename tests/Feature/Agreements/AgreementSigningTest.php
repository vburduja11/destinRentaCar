<?php

use App\Domain\Agreements\AgreementStatus;
use App\Domain\Payments\FakePaymentGateway;
use App\Domain\Payments\PaymentGateway;
use App\Http\Controllers\Payments\BookingController;
use App\Livewire\Booking\BookingFlow;
use App\Livewire\Booking\SignAgreement;
use App\Models\Agreement;
use App\Models\Payment;
use App\Models\Reservation;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/* Booking step 7 (Figma 316:1768): sign online; rule 25 decides; airport bookings always sign online (spec §15). */

beforeEach(fn () => paymentsWorld($this));

function paidBooking(string $pickupPlace = 'office'): Testable
{
    $flow = Livewire::withQueryParams(['pickup' => '2027-06-11T10:00', 'return' => '2027-06-14T10:00', 'pickup_place' => $pickupPlace, 'return_place' => $pickupPlace])
        ->test(BookingFlow::class)
        ->call('select', 'ford-mustang')->call('next')
        ->set('renter', ['name' => 'Jordan A. Reyes', 'email' => 'jordan.reyes@example.com', 'phone' => '(850) 555-0142', 'dob' => '1990-04-02', 'address' => '1 Example St, Destin, FL', 'city' => 'Destin', 'homeState' => 'Florida, USA', 'zip' => '32541', 'insurer' => 'Example Mutual', 'policy' => 'EM-1', 'insuranceExpires' => '2030-01-01'])
        ->set('license', ['number' => 'D000-0000-0000', 'state' => 'Florida, USA', 'issued' => '2020-01-01', 'expires' => '2030-01-01'])
        ->set('consent', true)->photo('licensePhoto')->photo('insurancePhoto', 'insurance.png')
        ->call('next')
        ->set('agree', ['terms' => true, 'card' => true, 'same' => true])
        ->call('pay');
    $gateway = app(PaymentGateway::class);
    assert($gateway instanceof FakePaymentGateway);
    $gateway->pay(Payment::sole()->stripe_payment_intent_id);

    return $flow->call('paid');
}

/** A finger-drawn signature: strokes of [x, y] points. */
function scribble(): array
{
    return [[[10, 40], [30, 10], [50, 60], [70, 15], [90, 50], [120, 30]]];
}

function signingPage(Reservation $reservation): Testable
{
    return Livewire::test(SignAgreement::class, ['number' => $reservation->number]);
}

it('issues agreement RA-10001 version 1 when the booking is paid', function () {
    paidBooking();

    $agreement = Agreement::sole();
    expect($agreement->number)->toBe('RA-10001')
        ->and($agreement->version)->toBe(1)
        ->and($agreement->status)->toBe(AgreementStatus::Waiting)
        ->and($agreement->reservation->number)->toBe('DRC-10001')
        ->and($agreement->agreement_template_id)->not->toBeNull();
});

it('goes to the signing step after payment when renters sign online', function () {
    setPolicy('booking.signing', 'online');

    paidBooking()->assertRedirectContains('/booking/DRC-10001/agreement');
});

it('skips the signing step when renters sign at pickup', function () {
    setPolicy('booking.signing', 'at_pickup');

    paidBooking()->assertRedirectContains('/booking/DRC-10001/confirmed');
    $this->get(app(BookingController::class)->confirmationUrl(Reservation::sole()))
        ->assertSee('You’ll sign the agreement at pickup');
});

it('always signs online for an airport pickup, because nobody meets the renter', function () {
    setPolicy('booking.signing', 'at_pickup');
    setPolicy('delivery.places', ['office', 'vps']);
    setPolicy('delivery.airport_fee_cents', 2500);

    paidBooking('vps')->assertRedirectContains('/booking/DRC-10001/agreement');
});

it('opens the signing page only from a signed link', function () {
    setPolicy('booking.signing', 'online');
    paidBooking();

    $this->get('/booking/DRC-10001/agreement')->assertForbidden();
    $this->get(URL::signedRoute('booking.agreement', ['number' => 'DRC-10001']))->assertOk()
        ->assertSee('Sign your rental agreement')
        ->assertSee('The agreement is finalized at pickup, when we add mileage and fuel.')
        ->assertSee('Initial the key terms')
        ->assertSee('Fuel and refuel charge')->assertSee('Damage and cleaning')
        ->assertSee('Prohibited uses: smoking, pets, off-road driving, leaving Florida')->assertSee('Your own insurance is primary')
        ->assertSee('is primary for the limits of liability');
});

it('signs only with all four initials, a signature and e-sign consent', function () {
    setPolicy('booking.signing', 'online');
    paidBooking();
    $reservation = Reservation::sole();

    signingPage($reservation)->call('sign')
        ->assertHasErrors(['initials.fuel', 'initials.damage', 'initials.prohibited', 'initials.insurance', 'signature', 'consent']);

    signingPage($reservation)
        ->set('initials', ['fuel' => 'JAR', 'damage' => 'JAR', 'prohibited' => 'JAR', 'insurance' => 'JAR'])
        ->set('signature', scribble())
        ->set('consent', true)
        ->call('sign')
        ->assertHasNoErrors()
        ->assertRedirectContains('/booking/DRC-10001/confirmed');

    $agreement = Agreement::sole();
    expect($agreement->status)->toBe(AgreementStatus::Signed)
        ->and($agreement->signed_via)->toBe('online')
        ->and($agreement->renter_signed_at)->not->toBeNull()
        ->and($agreement->initials)->toHaveKeys(['fuel', 'damage', 'prohibited', 'insurance'])
        ->and($agreement->content_hash)->toHaveLength(64)
        ->and($agreement->signaturePath('renter'))->toStartWith('M10 40');

    $this->get(app(BookingController::class)->confirmationUrl($reservation))->assertSee('Agreement signed');
});

it('refuses a signature that is only a dot', function () {
    setPolicy('booking.signing', 'online');
    paidBooking();

    signingPage(Reservation::sole())
        ->set('initials', ['fuel' => 'JAR', 'damage' => 'JAR', 'prohibited' => 'JAR', 'insurance' => 'JAR'])
        ->set('signature', [[[10, 10], [11, 10]]])
        ->set('consent', true)
        ->call('sign')
        ->assertHasErrors('signature');
});

it('shows a signed agreement read-only and does not sign it twice', function () {
    setPolicy('booking.signing', 'online');
    paidBooking();
    $reservation = Reservation::sole();
    signingPage($reservation)
        ->set('initials', ['fuel' => 'JAR', 'damage' => 'JAR', 'prohibited' => 'JAR', 'insurance' => 'JAR'])
        ->set('signature', scribble())->set('consent', true)->call('sign');
    $hash = Agreement::sole()->content_hash;

    signingPage($reservation)->assertSee('You signed this agreement')->call('sign');
    expect(Agreement::sole()->content_hash)->toBe($hash);
});
