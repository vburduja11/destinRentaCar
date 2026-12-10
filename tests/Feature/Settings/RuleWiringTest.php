<?php

use App\Domain\Deposits\Deposits;
use App\Domain\Deposits\DepositStatus;
use App\Domain\Drivers\DriverReview;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Emails\EmailKind;
use App\Domain\Manage\ManageAccess;
use App\Domain\Manage\RejectedDriverRefund;
use App\Domain\Payments\CashPayments;
use App\Domain\Payments\PaymentMethods;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Settings\SettingStatus;
use App\Filament\Pages\ReservationWorkspace;
use App\Mail\BookingEmail;
use App\Models\Driver;
use App\Models\Setting;
use App\Support\LocalTime;
use Database\Seeders\FleetCatalogSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| QA BUG-07: rules 19, 23 and 24 were editable but did nothing. Each value now has an effect.
*/

beforeEach(function () {
    seedSettings();
    $this->seed(FleetCatalogSeeder::class);
    $this->travelTo(LocalTime::toUtc('2027-06-08 09:00'));
    Mail::fake();
    setPolicy('money.deposit_default_cents', 25000);
    $this->r = bookingWithSavedCard($this);
    $this->driver = Driver::create(['customer_id' => $this->r->customer_id, 'name' => 'Jordan A. Reyes', 'dob' => '1990-04-18',
        'license_number' => 'D000-0000-0000', 'license_state' => 'Florida, USA', 'license_expires' => '2030-04-18',
        'status' => DriverStatus::Pending, 'submitted_at' => now()]);
    $this->r->drivers()->attach($this->driver, ['role' => 'main']);
});

/* ---- Rule 19: payment options ---- */

it('offers Apple Pay and Google Pay only when rule 19 accepts them', function () {
    $methods = app(PaymentMethods::class);
    expect($methods->wallets())->toBe(['applePay' => 'auto', 'googlePay' => 'auto']);   // not set yet: as before

    setPolicy('money.payment_methods', ['card', 'debit', 'apple_pay']);
    $methods = app(PaymentMethods::class);
    expect($methods->wallets())->toBe(['applePay' => 'auto', 'googlePay' => 'never'])
        ->and($methods->accepted())->toBe('Credit cards, debit cards and Apple Pay');

    $this->r->update(['status' => ReservationStatus::PendingPayment]);
    $this->r->payments()->delete();
    app(ManageAccess::class)->grant($this->r);
    $this->get(route('manage.pay', $this->r->number))->assertOk()
        ->assertSee('data-apple-pay="auto"', false)->assertSee('data-google-pay="never"', false)
        ->assertSee('We accept credit cards, debit cards and Apple Pay.');
});

it('keeps cash off until the Owner turns it on in rule 19', function () {
    $this->r->payments()->delete();
    $this->r->update(['status' => ReservationStatus::PendingPayment]);

    expect(fn () => app(CashPayments::class)->record($this->r, manager()))
        ->toThrow(ValidationException::class, 'Cash is off. Only the Owner can turn it on (rule 19).');

    $this->actingAs(manager());
    Livewire::test(ReservationWorkspace::class, ['number' => $this->r->number])
        ->assertSeeHtml('title="Card only: cash is off in rule 19"');
});

it('records cash for the full amount owed only, confirms the booking and logs it', function () {
    setPolicy('money.cash_enabled', true);
    $this->r->payments()->delete();
    $this->r->update(['status' => ReservationStatus::PendingPayment]);
    $this->actingAs($clerk = manager());

    Livewire::test(ReservationWorkspace::class, ['number' => $this->r->number])
        ->call('recordCash')->assertNotified('Cash recorded · $322.50');

    $cash = $this->r->payments()->sole();
    expect($cash->method)->toBe('cash')->and($cash->amount_cents)->toBe(32250)->and($cash->stripe_payment_intent_id)->toBeNull()
        ->and($this->r->fresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and(Activity::query()->where('subject_id', $this->r->id)->where('causer_id', $clerk->id)->where('description', 'Cash recorded · $322.50')->exists())->toBeTrue();

    expect(fn () => app(CashPayments::class)->record($this->r->fresh(), $clerk))->toThrow(ValidationException::class, 'Nothing is owed on this booking.');
});

/* ---- Rule 23: approval timing ---- */

it('tells renters the approval time from rule 23', function () {
    expect(app(DriverReview::class)->waitingMessage())->toBe('Usually within a few hours.');
    setPolicy('drivers.approval_target_hours', 4);
    expect(app(DriverReview::class)->waitingMessage())->toBe('Usually within 4 hours.');
});

it('reminds staff once when a license waits longer than rule 23 allows', function () {
    setPolicy('drivers.approval_target_hours', 4);
    manager(['email' => 'manager@example.com']);

    $this->travel(3)->hours();
    $this->artisan('licenses:remind')->assertSuccessful();
    Mail::assertNotSent(BookingEmail::class, fn (BookingEmail $m) => $m->kind === EmailKind::StaffLicenseToReview);

    $this->travel(2)->hours();
    $this->artisan('licenses:remind')->assertSuccessful();
    $this->artisan('licenses:remind')->assertSuccessful();
    Mail::assertSent(BookingEmail::class, fn (BookingEmail $m) => $m->kind === EmailKind::StaffLicenseToReview
        && str_starts_with($m->message->subject, 'Waiting over 4 hours · ') && $m->hasTo('manager@example.com'));
    expect(Mail::sent(BookingEmail::class)->map(fn (BookingEmail $m) => $m->kind->value.' '.$m->to[0]['address'])->all())->toBe(['s02 manager@example.com']);
});

it('sends no reminder while rule 23 has no target', function () {
    $this->travel(2)->days();
    $this->artisan('licenses:remind')->assertSuccessful();

    Mail::assertNothingSent();
});

/* ---- Rule 24: refund when a driver is rejected ---- */

it('seeds rule 24 as a full refund that still needs the client\'s approval', function () {
    $s = Setting::firstWhere('key', 'money.driver_rejected_refund');

    expect($s->value)->toBe('full')->and($s->status)->toBe(SettingStatus::NeedsClientApproval);
});

it('cancels with a full refund and releases the deposit hold when the only driver is rejected (rule 24 full)', function () {
    $hold = app(Deposits::class)->place($this->r, counterStaff());
    $this->driver->update(['status' => DriverStatus::Rejected]);
    $this->actingAs($clerk = manager());

    Livewire::test(ReservationWorkspace::class, ['number' => $this->r->number])
        ->assertSee('Refund · driver not approved · $322.50')
        ->call('refundRejectedDriver')->assertNotified('Booking cancelled · $322.50 refunded');

    $r = $this->r->fresh();
    expect($r->status)->toBe(ReservationStatus::Cancelled)
        ->and((int) $r->refunds()->sum('amount_cents'))->toBe(32250)
        ->and($hold->fresh()->status)->toBe(DepositStatus::Released)
        ->and(Activity::query()->where('subject_id', $r->id)->where('description', 'Booking cancelled: driver not approved (rule 24: full refund)')->exists())->toBeTrue();
});

it('uses the cancellation rules when rule 24 says so', function () {
    setPolicy('money.driver_rejected_refund', 'cancellation_policy');
    setPolicy('booking.free_cancellation_hours', 48);
    setPolicy('booking.late_cancellation_refund_bps', 5000);
    $this->travelTo(LocalTime::toUtc('2027-06-10 12:00'));   // inside 48 h of pickup: half back
    $this->driver->update(['status' => DriverStatus::Rejected]);

    expect(app(RejectedDriverRefund::class)->quote($this->r)->refundCents)->toBe(16125);
});

it('cancels with no refund when rule 24 says none', function () {
    setPolicy('money.driver_rejected_refund', 'none');
    $this->driver->update(['status' => DriverStatus::Rejected]);

    $quote = app(RejectedDriverRefund::class)->apply($this->r, manager());

    expect($quote->refundCents)->toBe(0)->and($this->r->fresh()->status)->toBe(ReservationStatus::Cancelled)
        ->and($this->r->refunds()->count())->toBe(0);
});

it('offers no refund while another driver on the booking is approved', function () {
    $this->driver->update(['status' => DriverStatus::Rejected]);
    $other = Driver::create(['customer_id' => $this->r->customer_id, 'name' => 'Sam R. Ortiz', 'dob' => '1988-02-02',
        'license_number' => 'D000-0000-0001', 'license_state' => 'Florida, USA', 'license_expires' => '2030-04-18', 'status' => DriverStatus::Approved]);
    $this->r->drivers()->attach($other, ['role' => 'additional']);

    expect(fn () => app(RejectedDriverRefund::class)->apply($this->r, manager()))
        ->toThrow(ValidationException::class, 'Another driver on this booking is approved. Offer them the car before refunding.');
});

it('asks for rule 24 first when it is not set', function () {
    setPolicy('money.driver_rejected_refund', null);
    $this->driver->update(['status' => DriverStatus::Rejected]);

    expect(fn () => app(RejectedDriverRefund::class)->apply($this->r, manager()))
        ->toThrow(ValidationException::class, 'Set the refund for a rejected driver in rule 24 first.');
});
