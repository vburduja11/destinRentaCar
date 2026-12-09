<?php

use App\Domain\Drivers\DriverStatus;
use App\Domain\Payments\FakePaymentGateway;
use App\Domain\Payments\PaymentGateway;
use App\Livewire\Booking\BookingFlow;
use App\Models\Driver;
use App\Models\Payment;
use App\Models\Reservation;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/* Booking step 4 (Figma 314:1902): the renter, license and insurance card are saved, encrypted, and reach staff once paid. */

beforeEach(function () {
    paymentsWorld($this);
    Storage::fake('licenses');
});

function atDrivers(): Testable
{
    return Livewire::withQueryParams(['pickup' => '2027-06-11T10:00', 'return' => '2027-06-14T10:00', 'pickup_place' => 'office', 'return_place' => 'office'])
        ->test(BookingFlow::class)
        ->call('select', 'ford-mustang')->call('next')
        ->set('renter', ['name' => 'Jordan A. Reyes', 'email' => 'jordan.reyes@example.com', 'phone' => '(555) 010-0142', 'dob' => '1990-04-02', 'address' => '1 Example St, Destin, FL', 'insurer' => 'Example Mutual', 'policy' => 'EM-9988-7766'])
        ->set('license', ['number' => 'D000-0000-0000', 'state' => 'Florida, USA', 'issued' => '2020-01-01', 'expires' => '2030-01-01'])
        ->set('consent', true);
}

it('asks for the license photo and the insurance card before moving on', function () {
    atDrivers()->call('next')
        ->assertHasErrors(['licensePhoto' => 'required', 'insurancePhoto' => 'required'])
        ->assertSet('step', 'drivers');
});

it('does not ask for the insurance card when the owner turns that off', function () {
    setPolicy('drivers.insurance_card_required', false);

    atDrivers()->photo('licensePhoto', 'license.jpg')
        ->call('next')
        ->assertHasNoErrors()
        ->assertSet('step', 'review');
});

it('refuses a PDF in place of a photo', function () {
    atDrivers()->photo('licensePhoto', 'license.pdf', '%PDF-1.4 not a photo')
        ->call('next')
        ->assertHasErrors(['licensePhoto']);
});

it('saves the renter as a draft with WebP photos, then queues them for staff once paid', function () {
    $flow = atDrivers()
        ->photo('licensePhoto', 'license.jpg')
        ->photo('insurancePhoto', 'insurance.png')
        ->call('next')
        ->assertSet('step', 'review');

    $driver = Driver::sole();
    expect($driver->status)->toBe(DriverStatus::Draft)
        ->and($driver->images()->pluck('kind')->sort()->values()->all())->toBe(['insurance', 'license'])
        ->and(Storage::disk('licenses')->allFiles())->toHaveCount(2);

    // Going back to change extras moves the hold; the draft goes with it.
    $flow->call('edit', 'extras')->call('next')->call('next')->assertSet('step', 'review')
        ->set('agree', ['terms' => true, 'card' => true, 'same' => true])
        ->call('pay');
    expect(Driver::count())->toBe(1);

    $gateway = app(PaymentGateway::class);
    assert($gateway instanceof FakePaymentGateway);
    $gateway->pay(Payment::sole()->stripe_payment_intent_id);
    $flow->call('paid');

    $reservation = Reservation::sole();
    $driver->refresh();
    expect($driver->status)->toBe(DriverStatus::Pending)
        ->and($driver->customer_id)->toBe($reservation->customer_id)
        ->and($reservation->drivers()->sole()->is($driver))->toBeTrue()
        ->and($reservation->drivers()->sole()->pivot->role)->toBe('main')
        ->and($driver->submitted_at)->not->toBeNull();
});

it('keeps the photos it already has when the renter comes back to the step', function () {
    $flow = atDrivers()
        ->photo('licensePhoto', 'license.jpg')
        ->photo('insurancePhoto', 'insurance.png')
        ->call('next');

    $flow->call('edit', 'drivers')->assertSee('Added · Driver’s license')->call('next')->assertHasNoErrors()->assertSet('step', 'review');
    expect(Driver::count())->toBe(1);
});
