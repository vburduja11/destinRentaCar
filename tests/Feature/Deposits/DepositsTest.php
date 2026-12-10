<?php

use App\Domain\Deposits\DepositPlanner;
use App\Domain\Deposits\Deposits;
use App\Domain\Deposits\DepositStatus;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Deposit;
use App\Models\Location;
use App\Models\VehicleClass;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Validation\ValidationException;

/* Spec §10 and Notion I6: the deposit hold from placing to settling. Amounts and timing only from rules 4–7. */

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo(LocalTime::toUtc('2027-06-11 09:00'));
    setPolicy('money.deposit_default_cents', 25000);
    $this->reservation = bookingWithSavedCard($this);
    $this->deposits = app(Deposits::class);
    $this->clerk = counterStaff();
});

function returnLine(object $test, string $label, int $cents): void
{
    $test->reservation->lines()->create(['kind' => 'other', 'stage' => 'return', 'label' => $label, 'quantity' => 1, 'amount_cents' => $cents]);
}

it('takes the deposit from rule 4, or from the car class when it has its own', function () {
    $planner = app(DepositPlanner::class);
    expect($planner->amountFor($this->reservation))->toBe(25000);

    VehicleClass::whereKey($this->reservation->vehicle_class_id)->update(['deposit_cents' => 40000]);
    expect($planner->amountFor($this->reservation->fresh()))->toBe(40000);
});

it('refuses to place a hold while rule 4 has no amount', function () {
    setPolicy('money.deposit_default_cents', null);

    expect(fn () => $this->deposits->place($this->reservation, $this->clerk))
        ->toThrow(ValidationException::class, 'Set the deposit hold in rule 4 first.');
});

it('places the hold at pickup on the card saved at booking, once', function () {
    $deposit = $this->deposits->place($this->reservation, $this->clerk);

    expect($deposit->status)->toBe(DepositStatus::Held)
        ->and($deposit->amount_cents)->toBe(25000)
        ->and($deposit->card_last4)->toBe('4242')
        ->and($deposit->expires_at->toDateTimeString())->toBe(now()->addDays(7)->toDateTimeString())
        ->and($deposit->placed_by)->toBe($this->clerk->id)
        ->and($deposit->idempotency_key)->toStartWith('res:DRC-10458:deposit:1');

    $request = $this->gateway->requests[$deposit->idempotency_key];
    expect($request)->toMatchArray(['amount' => 25000, 'manual_capture' => true, 'customer' => 'cus_fake_drc10458', 'payment_method' => 'pm_fake_saved', 'off_session' => false])
        ->and($request['metadata'])->toMatchArray(['booking' => 'DRC-10458', 'purpose' => 'deposit']);

    expect($this->deposits->place($this->reservation, $this->clerk)->id)->toBe($deposit->id)
        ->and($this->gateway->requests)->toHaveCount(1);
});

it('waits for 3-D Secure on the iPad, then holds', function () {
    $this->gateway->nextHold = 'requires_action';
    $deposit = $this->deposits->place($this->reservation, $this->clerk);
    expect($deposit->status)->toBe(DepositStatus::NeedsAction)->and($deposit->client_secret)->not->toBeNull();

    $this->gateway->authenticate($deposit->stripe_payment_intent_id);
    $deposit = $this->deposits->refresh($deposit);

    expect($deposit->status)->toBe(DepositStatus::Held)->and($deposit->client_secret)->toBeNull();
});

it('records a declined hold and tries again as a new attempt', function () {
    $this->gateway->nextHold = 'declined';
    $first = $this->deposits->place($this->reservation, $this->clerk);
    expect($first->status)->toBe(DepositStatus::Failed)->and($first->failure_code)->toBe('card_declined');

    $this->gateway->nextHold = 'held';
    $second = $this->deposits->place($this->reservation, $this->clerk);
    expect($second->attempt)->toBe(2)->and($second->status)->toBe(DepositStatus::Held);
});

it('needs a saved card', function () {
    $this->reservation->payments()->update(['stripe_payment_method_id' => null]);

    expect(fn () => $this->deposits->place($this->reservation, $this->clerk))
        ->toThrow(ValidationException::class, 'There is no saved card on this booking.');
});

it('releases the whole hold after a clean return', function () {
    $deposit = $this->deposits->place($this->reservation, $this->clerk);

    $deposit = $this->deposits->settle($deposit, manager());

    expect($deposit->status)->toBe(DepositStatus::Released)
        ->and($this->gateway->canceled)->toBe([$deposit->stripe_payment_intent_id])
        ->and($this->reservation->fresh()->balanceCents())->toBe(0);
});

it('keeps the return charges from the hold and releases the rest', function () {
    $deposit = $this->deposits->place($this->reservation, $this->clerk);
    returnLine($this, 'Refuel 1/2 tank', 2475);
    returnLine($this, '12 miles over the allowance', 300);
    returnLine($this, 'Cleaning', 4500);

    $deposit = $this->deposits->settle($deposit, manager());

    expect($deposit->status)->toBe(DepositStatus::PartlyKept)
        ->and($deposit->kept_cents)->toBe(7275)
        ->and($deposit->settle_reason)->toBe('Return charges: Refuel 1/2 tank, 12 miles over the allowance, Cleaning')
        ->and($this->gateway->captures[$deposit->stripe_payment_intent_id])->toBe(7275)
        ->and($this->reservation->payments()->where('purpose', 'deposit_kept')->sole()->amount_cents)->toBe(7275)
        ->and($this->reservation->fresh()->balanceCents())->toBe(0);
});

it('keeps the whole hold and charges the saved card for the rest above it', function () {
    $deposit = $this->deposits->place($this->reservation, $this->clerk);
    returnLine($this, 'New damage #1 · scratch · front bumper', 30000);

    $deposit = $this->deposits->settle($deposit, manager());

    $extra = $this->reservation->payments()->where('purpose', 'extra_charge')->sole();
    expect($deposit->status)->toBe(DepositStatus::Kept)
        ->and($extra->amount_cents)->toBe(5000)
        ->and($extra->status)->toBe(PaymentStatus::Succeeded)
        ->and($this->reservation->fresh()->balanceCents())->toBe(0);
});

it('leaves the difference due when the saved card is declined', function () {
    $deposit = $this->deposits->place($this->reservation, $this->clerk);
    returnLine($this, 'New damage #1 · scratch · front bumper', 30000);
    $this->gateway->nextCharge = 'declined';

    $this->deposits->settle($deposit, manager());

    expect($this->reservation->payments()->where('purpose', 'extra_charge')->sole()->status)->toBe(PaymentStatus::Failed)
        ->and($this->reservation->fresh()->balanceCents())->toBe(5000);
});

it('keeps part of the hold by hand only with a reason and up to the hold', function () {
    $deposit = $this->deposits->place($this->reservation, $this->clerk);

    expect(fn () => $this->deposits->capture($deposit, 5000, ' ', manager()))->toThrow(ValidationException::class, 'Write why')
        ->and(fn () => $this->deposits->capture($deposit, 25001, 'Too much', manager()))->toThrow(ValidationException::class, 'up to the hold');

    $kept = $this->deposits->capture($deposit, 25000, 'New scratch, front bumper · return inspection #3', manager());
    expect($kept->status)->toBe(DepositStatus::Kept)
        ->and(fn () => $this->deposits->release($kept))->toThrow(ValidationException::class, 'no longer on hold');
});

it('starts the release clock (rule 7) when the return inspection is finished, and settles when it runs out', function () {
    setPolicy('money.deposit_release_hours', 48);
    $deposit = $this->deposits->place($this->reservation, $this->clerk);
    $this->reservation->update(['status' => ReservationStatus::Returned]);
    $this->deposits->scheduleRelease($this->reservation, now());
    expect($deposit->fresh()->release_at->toDateTimeString())->toBe(now()->addHours(48)->toDateTimeString());

    $this->travel(47)->hours();
    $this->artisan('deposits:run')->assertSuccessful();
    expect($deposit->fresh()->status)->toBe(DepositStatus::Held);

    $this->travel(2)->hours();
    $this->artisan('deposits:run')->expectsOutputToContain('settled 1')->assertSuccessful();
    expect($deposit->fresh()->status)->toBe(DepositStatus::Released);
});

it('places a scheduled hold off session when rule 5 says hours before pickup', function () {
    setPolicy('money.deposit_timing', 'before_pickup');
    setPolicy('money.deposit_hours_before', 24);
    $deposit = $this->deposits->schedule($this->reservation);
    expect($deposit->status)->toBe(DepositStatus::Scheduled)
        ->and($deposit->place_at->toDateTimeString())->toBe(LocalTime::toUtc('2027-06-11 10:00')->subDay()->toDateTimeString());

    $this->artisan('deposits:run')->expectsOutputToContain('Placed 1')->assertSuccessful();

    expect($deposit->fresh()->status)->toBe(DepositStatus::Held)
        ->and($this->gateway->requests[$deposit->idempotency_key]['off_session'])->toBeTrue();
});

it('places airport holds by the airport choice of rule 5', function () {
    setPolicy('money.deposit_timing', 'at_pickup');
    setPolicy('money.airport_deposit_timing', 'at_booking');
    $planner = app(DepositPlanner::class);
    expect($planner->placeAt($this->reservation))->toBeNull();

    $this->reservation->update(['pickup_location_id' => Location::firstWhere('code', 'vps')->id]);
    expect($planner->placeAt($this->reservation->fresh())?->toDateTimeString())->toBe(now()->toDateTimeString());
});

it('renews a hold about to expire on a long trip when rule 6 says so, else flags it once', function () {
    $deposit = $this->deposits->place($this->reservation, $this->clerk);
    $this->reservation->update(['status' => ReservationStatus::CheckedOut]);
    $this->travel(6 * 24 + 1)->hours();
    setPolicy('money.long_rental_deposit', 'charge_and_refund');

    $this->artisan('deposits:run')->expectsOutputToContain('flagged 1')->assertSuccessful();
    expect($deposit->fresh()->expiry_alerted_at)->not->toBeNull();
    $this->artisan('deposits:run')->expectsOutputToContain('flagged 0')->assertSuccessful();

    setPolicy('money.long_rental_deposit', 'reauthorize');
    $this->artisan('deposits:run')->expectsOutputToContain('renewed 1')->assertSuccessful();

    $new = Deposit::query()->where('attempt', 2)->sole();
    expect($deposit->fresh()->status)->toBe(DepositStatus::Replaced)
        ->and($deposit->fresh()->replaced_by_id)->toBe($new->id)
        ->and($new->status)->toBe(DepositStatus::Held)
        ->and($this->gateway->canceled)->toBe([$deposit->stripe_payment_intent_id]);
});

it('marks the hold placed from the webhook once 3-D Secure is done on the iPad', function () {
    config(['services.stripe.webhook_secret' => 'whsec_test_secret']);
    $this->gateway->nextHold = 'requires_action';
    $deposit = $this->deposits->place($this->reservation, $this->clerk);
    $this->gateway->authenticate($deposit->stripe_payment_intent_id);

    $payload = json_encode(['id' => 'evt_hold', 'type' => 'payment_intent.amount_capturable_updated', 'data' => ['object' => ['id' => $deposit->stripe_payment_intent_id]]]);
    $this->call('POST', '/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => stripeSignature($payload), 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();

    expect($deposit->fresh()->status)->toBe(DepositStatus::Held);
});

it('settles the return charges when the return inspection is done and rule 7 is 0 hours', function () {
    setPolicy('money.deposit_release_hours', 0);
    $deposit = $this->deposits->place($this->reservation, $this->clerk);
    returnLine($this, 'Cleaning', 4500);
    $this->reservation->update(['status' => ReservationStatus::Returned]);
    $this->deposits->scheduleRelease($this->reservation, now());

    $this->artisan('deposits:run')->assertSuccessful();

    expect($deposit->fresh()->status)->toBe(DepositStatus::PartlyKept)->and($deposit->fresh()->kept_cents)->toBe(4500);
});
