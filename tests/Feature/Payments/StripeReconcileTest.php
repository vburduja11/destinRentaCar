<?php

use App\Domain\Deposits\DepositStatus;
use App\Domain\Deposits\RefundStatus;
use App\Domain\Payments\FakePaymentGateway;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\StripeReconcile;
use App\Mail\StaffReport;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;
use Spatie\Activitylog\Models\Activity;

/*
| QA BUG-05 / spec §10: every night at 04:00 Central Time, compare the last 36 hours of Stripe payments,
| holds and refunds with ours, both ways. Each difference goes to the activity log; staff get one email.
*/

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo('2027-06-11 09:00');
    Mail::fake();
    $this->gateway = new FakePaymentGateway;
    app()->instance(PaymentGateway::class, $this->gateway);
    $this->owner = owner(['email' => 'owner@example.com']);
    $this->r = reservationWithAgreement('DRC-10458', 'Jordan A. Reyes')->reservation;
    $this->paidIntent = function (int $cents, string $key) {
        $intent = $this->gateway->createPaymentIntent($cents, $key);
        $this->gateway->confirmCharge($intent->id);

        return $intent->id;
    };
    $this->payment = fn (string $pi, int $cents, PaymentStatus $status = PaymentStatus::Succeeded) => $this->r->payments()->create([
        'customer_id' => $this->r->customer_id, 'purpose' => 'booking', 'method' => 'card', 'status' => $status,
        'amount_cents' => $cents, 'idempotency_key' => 'k:'.$pi, 'stripe_payment_intent_id' => $pi, 'paid_at' => now(),
    ]);
});

it('finds nothing when Stripe and the admin agree, and says so in the log', function () {
    ($this->payment)(($this->paidIntent)(32250, 'a'), 32250);

    expect(app(StripeReconcile::class)->run())->toBe([]);
    Mail::assertNothingSent();
    expect(Activity::query()->where('log_name', 'stripe-reconcile')->sole()->description)->toBe('Stripe reconcile: no differences');
});

it('flags a Stripe payment the admin has as unpaid', function () {
    $pi = ($this->paidIntent)(32250, 'a');
    ($this->payment)($pi, 32250, PaymentStatus::Pending);

    expect(app(StripeReconcile::class)->run())->toBe(["{$pi} · DRC-10458: Stripe says succeeded \$322.50, the admin says pending."]);
});

it('flags a Stripe payment with no record in the admin', function () {
    $pi = ($this->paidIntent)(5000, 'b');

    expect(app(StripeReconcile::class)->run())->toBe(["{$pi}: Stripe has a succeeded payment of \$50.00 that is not in the admin."]);
});

it('flags a different amount', function () {
    $pi = ($this->paidIntent)(32250, 'a');
    ($this->payment)($pi, 30000);

    expect(app(StripeReconcile::class)->run())->toBe(["{$pi} · DRC-10458: Stripe took \$322.50, the admin recorded \$300.00."]);
});

it('flags a payment the admin marked paid that Stripe never took', function () {
    $intent = $this->gateway->createPaymentIntent(32250, 'c');
    ($this->payment)($intent->id, 32250);

    expect(app(StripeReconcile::class)->run())->toBe(["{$intent->id} · DRC-10458: Stripe says requires_payment_method, the admin says succeeded."]);
});

it('flags a deposit hold that is still on the card but released in the admin', function () {
    $this->gateway->seedHold('pi_fake_hold_1', 25000);
    $this->gateway->track('pi_fake_hold_1');
    $this->r->deposits()->create(['attempt' => 1, 'status' => DepositStatus::Released, 'amount_cents' => 25000,
        'idempotency_key' => 'dep:1', 'stripe_payment_intent_id' => 'pi_fake_hold_1']);

    expect(app(StripeReconcile::class)->run())->toBe(['pi_fake_hold_1 · DRC-10458: the deposit hold is still on the card at Stripe, the admin says released.']);
});

it('flags a refund Stripe finished that the admin still shows as pending', function () {
    $pi = ($this->paidIntent)(32250, 'a');
    $payment = ($this->payment)($pi, 32250);
    $refund = $this->gateway->refund($pi, 10000, 'refund:1');
    $this->r->refunds()->create(['payment_id' => $payment->id, 'amount_cents' => 10000, 'reason' => 'Cancelled', 'status' => RefundStatus::Pending,
        'idempotency_key' => 'refund:1', 'stripe_refund_id' => $refund->id]);

    expect(app(StripeReconcile::class)->run())->toBe(["{$refund->id} · DRC-10458: Stripe says the refund of \$100.00 is succeeded, the admin says pending."]);
});

it('writes each difference to the activity log and emails the owners and managers once', function () {
    $pi = ($this->paidIntent)(5000, 'b');
    manager(['email' => 'manager@example.com']);
    counterStaff(['email' => 'counter@example.com']);

    $this->artisan('stripe:reconcile')->assertSuccessful();

    expect(Activity::query()->where('log_name', 'stripe-reconcile')->pluck('description')->all())
        ->toBe(["{$pi}: Stripe has a succeeded payment of \$50.00 that is not in the admin.", 'Stripe reconcile: 1 difference']);
    Mail::assertSent(StaffReport::class, fn (StaffReport $m) => $m->hasTo('owner@example.com') && str_contains($m->message->subject, '1 difference'));
    Mail::assertSent(StaffReport::class, fn (StaffReport $m) => $m->hasTo('manager@example.com'));
    Mail::assertNotSent(StaffReport::class, fn (StaffReport $m) => $m->hasTo('counter@example.com'));
});

it('only looks at the last 36 hours', function () {
    ($this->paidIntent)(5000, 'old');
    $this->travel(37)->hours();

    expect(app(StripeReconcile::class)->run())->toBe([]);
});

it('runs every day at 04:00 Central Time', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'stripe:reconcile'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 4 * * *')
        ->and($event->timezone)->toBe('America/Chicago');
});
