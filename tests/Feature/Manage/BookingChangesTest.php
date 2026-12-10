<?php

use App\Domain\Deposits\RefundStatus;
use App\Domain\Manage\BookingChanges;
use App\Domain\Manage\ChangeStatus;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Driver;
use App\Models\Reservation;
use App\Support\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/* Spec §4.3 + Dec 9 decision: changes are re-checked, re-priced and paid in full when saved. */

beforeEach(function () {
    paymentsWorld($this);
    $this->reservation = managedBooking($this);
    $this->changes = app(BookingChanges::class);
});

function local(string $at): CarbonImmutable
{
    return CarbonImmutable::instance(LocalTime::toUtc($at));
}

it('re-prices a longer trip with the one calculator and charges the difference on the saved card', function () {
    $old = $this->reservation->total_cents;
    $q = $this->changes->quoteDates($this->reservation, local('2027-06-11 10:00'), local('2027-06-15 10:00'));

    expect($q->ok())->toBeTrue()
        ->and($q->quote->days)->toBe(4)
        ->and($q->difference())->toBe($q->newTotal() - $old)
        ->and($q->difference())->toBeGreaterThan(0);

    ['change' => $change, 'clientSecret' => $secret] = $this->changes->save($q);
    $r = $this->reservation->fresh();

    expect($secret)->toBeNull()
        ->and($change->status)->toBe(ChangeStatus::Applied)
        ->and($r->days)->toBe(4)
        ->and($r->total_cents)->toBe($q->newTotal())
        ->and(LocalTime::format($r->return_at, 'M j g:i A'))->toBe('Jun 15 10:00 AM')
        ->and($r->balanceCents())->toBe(0);

    $payment = $r->payments()->where('purpose', 'change')->sole();
    expect($payment->amount_cents)->toBe($q->difference())
        ->and($this->gateway->requests[$payment->idempotency_key])->toMatchArray(['off_session' => false, 'payment_method' => $r->payments()->where('purpose', 'booking')->sole()->stripe_payment_method_id]);
});

it('refunds the difference when the trip gets shorter', function () {
    $q = $this->changes->quoteDates($this->reservation, local('2027-06-11 10:00'), local('2027-06-13 10:00'));
    expect($q->difference())->toBeLessThan(0);

    $this->changes->save($q);
    $r = $this->reservation->fresh();

    expect($r->days)->toBe(2)
        ->and($r->refunds()->sole()->amount_cents)->toBe(-$q->difference())
        ->and($r->refunds()->sole()->status)->toBe(RefundStatus::Succeeded)
        ->and($r->lines()->count())->toBe(0)
        ->and($r->balanceCents())->toBe(0);
});

it('applies the change only after 3-D Secure goes through', function () {
    $this->gateway->nextCharge = 'requires_action';
    $q = $this->changes->quoteDates($this->reservation, local('2027-06-11 10:00'), local('2027-06-15 10:00'));

    ['change' => $change, 'clientSecret' => $secret] = $this->changes->save($q);
    expect($secret)->not->toBeNull()->and($change->status)->toBe(ChangeStatus::PendingPayment)
        ->and($this->reservation->fresh()->days)->toBe(3);

    $this->gateway->confirmCharge($change->payments()->sole()->stripe_payment_intent_id);
    expect($this->changes->refresh($change)->status)->toBe(ChangeStatus::Applied)
        ->and($this->reservation->fresh()->days)->toBe(4);
});

it('keeps the booking as it was when the saved card is declined', function () {
    $this->gateway->nextCharge = 'declined';
    $q = $this->changes->quoteDates($this->reservation, local('2027-06-11 10:00'), local('2027-06-15 10:00'));

    ['change' => $change] = $this->changes->save($q);

    expect($change->status)->toBe(ChangeStatus::Failed)
        ->and($change->payments()->sole()->status)->toBe(PaymentStatus::Failed)
        ->and($this->reservation->fresh()->days)->toBe(3);
});

it('refuses dates when the car is taken, and explains why', function () {
    $this->reservation->vehicleClass->vehicles()->update(['status' => 'retired']);

    $q = $this->changes->quoteDates($this->reservation, local('2027-06-11 10:00'), local('2027-06-15 10:00'));
    expect($q->ok())->toBeFalse()->and($q->problems)->toContain('The car is not free for these dates. Try other dates or call us.')
        ->and(fn () => $this->changes->save($q))->toThrow(ValidationException::class, 'The car is not free');
});

it('lets a started trip only move the return later', function () {
    $this->reservation->update(['status' => ReservationStatus::CheckedOut]);
    $this->travelTo(LocalTime::toUtc('2027-06-12 12:00'));

    $earlier = $this->changes->quoteDates($this->reservation, local('2027-06-11 10:00'), local('2027-06-13 10:00'));
    expect($earlier->problems)->toContain('Your trip has started, so you can only move the return later.');

    $extend = $this->changes->quoteDates($this->reservation, local('2027-06-20 10:00'), local('2027-06-16 10:00'));
    expect($extend->ok())->toBeTrue()->and($extend->trip->pickupAt->equalTo($this->reservation->pickup_at))->toBeTrue();
});

it('sends a request instead when instant changes are off (rule 10)', function () {
    setPolicy('booking.instant_changes', false);
    $q = $this->changes->quoteDates($this->reservation, local('2027-06-11 10:00'), local('2027-06-15 10:00'));

    ['change' => $change] = $this->changes->save($q);

    expect($change->status)->toBe(ChangeStatus::Requested)
        ->and($this->reservation->fresh()->days)->toBe(3)
        ->and($this->gateway->requests)->toHaveCount(1); // only the booking payment
});

it('adds extras and a driver, paid in full, and sends the driver to the staff queue', function () {
    setPolicy('drivers.additional_driver_fee_cents', 1500);
    setPolicy('drivers.additional_driver_fee_per', 'day');
    $driver = Driver::create(['name' => 'Sam R. Ortiz', 'dob' => '1992-02-02', 'license_number' => 'S000-000-00-000-0', 'license_state' => 'Florida', 'license_expires' => '2030-02-02', 'status' => 'draft']);

    $q = $this->changes->quoteAdditions($this->reservation, [$this->cooler->id => 1], $driver);
    expect($q->ok())->toBeTrue()
        ->and($q->quote->subtotalCents - $this->reservation->subtotal_cents)->toBe(3 * 1000 + 3 * 1500) // cooler + driver, 3 days each
        ->and($q->difference())->toBe($q->newTotal() - $this->reservation->total_cents);                // each total rounds its own tax

    $this->changes->save($q);
    $r = $this->reservation->fresh();

    expect($r->addons()->sole()->quantity)->toBe(1)
        ->and($r->drivers()->wherePivot('role', 'additional')->sole()->id)->toBe($driver->id)
        ->and($driver->fresh()->status->value)->toBe('pending')
        ->and($r->balanceCents())->toBe(0);
});

it('needs something to add', function () {
    expect($this->changes->quoteAdditions($this->reservation, [])->problems)->toContain('Add an extra or a driver first.');
});

it('applies a paid change from the webhook too, once', function () {
    $this->gateway->nextCharge = 'requires_action';
    ['change' => $change] = $this->changes->save($this->changes->quoteDates($this->reservation, local('2027-06-11 10:00'), local('2027-06-15 10:00')));
    $pi = $change->payments()->sole()->stripe_payment_intent_id;
    $this->gateway->confirmCharge($pi);

    $payload = json_encode(['id' => 'evt_change', 'type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => $pi]]]);
    $this->call('POST', '/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => stripeSignature($payload), 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();
    $this->changes->apply($change->fresh());

    expect($change->fresh()->status)->toBe(ChangeStatus::Applied)->and(Reservation::find($this->reservation->id)->days)->toBe(4)
        ->and($change->fresh()->payments()->sole()->status)->toBe(PaymentStatus::Succeeded);
});

it('will not price a change while a fee on the booking has no value (rule 20)', function () {
    $driver = Driver::create(['name' => 'Sam R. Ortiz', 'dob' => '1992-02-02', 'license_number' => 'S000-000-00-000-0', 'license_state' => 'Florida', 'license_expires' => '2030-02-02', 'status' => 'approved']);
    $this->reservation->drivers()->attach($driver->id, ['role' => 'additional']);

    $q = $this->changes->quoteDates($this->reservation, local('2027-06-11 10:00'), local('2027-06-15 10:00'));

    expect($q->ok())->toBeFalse()
        ->and($q->problems)->toContain('This change cannot be priced online yet. Call us and we will do it for you.');
});

it('lets staff approve a requested change: re-priced now and charged in full on the saved card', function () {
    setPolicy('booking.instant_changes', false);
    $change = $this->changes->save($this->changes->quoteDates($this->reservation, local('2027-06-11 10:00'), local('2027-06-15 10:00')))['change'];
    expect($change->status)->toBe(ChangeStatus::Requested);

    $done = $this->changes->approve($change, manager());

    expect($done->status)->toBe(ChangeStatus::Applied)
        ->and($done->source)->toBe('staff')
        ->and($this->reservation->fresh()->return_at->equalTo(local('2027-06-15 10:00')))->toBeTrue()
        ->and($done->payments()->sole()->status)->toBe(PaymentStatus::Succeeded)
        ->and(fn () => $this->changes->approve($done, manager()))->toThrow(ValidationException::class, 'This request was already handled.');
});

it('lets staff decline a requested change, which leaves the booking as it was', function () {
    setPolicy('booking.instant_changes', false);
    $before = $this->reservation->return_at;
    $change = $this->changes->save($this->changes->quoteDates($this->reservation, local('2027-06-11 10:00'), local('2027-06-15 10:00')))['change'];

    expect($this->changes->decline($change, manager(), 'No car that week')->status)->toBe(ChangeStatus::Canceled)
        ->and($this->reservation->fresh()->return_at->equalTo($before))->toBeTrue()
        ->and($change->payments()->count())->toBe(0);
});
