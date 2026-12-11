<?php

use App\Domain\Deposits\Deposits;
use App\Domain\Deposits\Refunds;
use App\Domain\Drivers\DriverReview;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Emails\BookingNotifier;
use App\Domain\Emails\EmailKind;
use App\Domain\Emails\Emails;
use App\Domain\Manage\PayLinks;
use App\Domain\Payments\PaymentRecorder;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Reservations\StaffEdits;
use App\Domain\Settings\BusinessIdentity;
use App\Jobs\ProcessStripeEvent;
use App\Mail\BookingEmail;
use App\Models\Driver;
use App\Models\EmailLog;
use App\Models\StripeEvent;
use App\Support\LocalTime;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/* Spec §6 emails (Figma 434:1375…): the right email at the right step, once, logged with its HTML, never a full card number. */

beforeEach(function () {
    paymentsWorld($this);
    Mail::fake();
    Storage::fake('documents');
    $this->owner = owner(['email' => 'owner@example.com']);
    $this->manager = manager(['email' => 'manager@example.com']);
    counterStaff(['email' => 'counter@example.com']);
});

function emailsSent(EmailKind $kind): Collection
{
    return Mail::sent(BookingEmail::class, fn (BookingEmail $m) => $m->kind === $kind);
}

it('confirms an online booking to the renter and tells owners and managers', function () {
    $r = managedBooking($this, name: 'Jordan A. Reyes');

    $c01 = emailsSent(EmailKind::BookingConfirmed);
    expect($c01)->toHaveCount(1)->and($c01->first()->hasTo('jordan.a.reyes@example.com'))->toBeTrue()
        ->and($c01->first()->message->heading)->toBe("You're booked, Jordan");
    $s01 = emailsSent(EmailKind::StaffNewBooking);
    expect($s01)->toHaveCount(2)->and($s01->pluck('to.0.address')->all())->toEqualCanonicalizing(['owner@example.com', 'manager@example.com']);

    $log = EmailLog::where('kind', 'c01')->first();
    expect($log->reservation_id)->toBe($r->id)->and($log->html)->toContain('#'.$r->number)->toContain('Manage my booking')
        ->not->toContain('4242424242424242');
});

it('sends the confirmation once even when Stripe tells us twice', function () {
    $r = managedBooking($this);
    app(PaymentRecorder::class)->succeeded($this->gateway->retrievePaymentIntent($r->payments()->first()->stripe_payment_intent_id));

    expect(emailsSent(EmailKind::BookingConfirmed))->toHaveCount(1)->and(EmailLog::where('kind', 'c01')->count())->toBe(1);
});

it('attaches the confirmation PDF and the calendar file', function () {
    config(['drc.email_pdfs' => true]);
    managedBooking($this);

    $names = EmailLog::where('kind', 'c01')->first()->attachments;
    expect($names)->toHaveCount(2)->and($names[0])->toStartWith('confirmation-DRC-')->and($names[1])->toEndWith('.ics');
});

it('renders a plain-text version without HTML', function () {
    $r = managedBooking($this);
    $mail = emailsSent(EmailKind::BookingConfirmed)->first();

    expect($mail->render())->toContain('<table');
    $text = view('mail.booking-text', ['m' => $mail->message, 'staff' => false, 'business' => app(BusinessIdentity::class)])->render();
    expect($text)->toContain('Booking: #'.$r->number)->not->toContain('<');
});

it('tells the renter about each license decision', function () {
    $r = managedBooking($this);
    $driver = Driver::create(['customer_id' => $r->customer_id, 'name' => 'Jordan A. Reyes', 'dob' => '1990-01-01', 'license_number' => 'R000-000-00-000-0', 'license_state' => 'Illinois, USA', 'license_expires' => '2030-01-01', 'status' => DriverStatus::Pending, 'submitted_at' => now()]);
    $r->drivers()->attach($driver, ['role' => 'main']);

    app(DriverReview::class)->askForNewPhoto($driver, $this->manager, 'The photo is blurry at the expiry date');
    expect(emailsSent(EmailKind::NewPhotoNeeded))->toHaveCount(1)
        ->and(emailsSent(EmailKind::NewPhotoNeeded)->first()->message->intro)->toContain('blurry at the expiry date');

    app(DriverReview::class)->reject($driver->fresh(), $this->manager, 'License expired');
    expect(emailsSent(EmailKind::LicenseNotApproved))->toHaveCount(1);
});

it('sends the pay link as the Figma "Payment needed" email', function () {
    $r = managedBooking($this);
    $r->update(['status' => ReservationStatus::PendingPayment, 'total_cents' => $r->total_cents + 5000]);

    $url = app(PayLinks::class)->send($r->fresh(), $this->manager);

    $m = emailsSent(EmailKind::PayLink)->first();
    expect($m->message->buttonUrl)->toBe($url)->and($m->message->buttonLabel)->toBe('Pay $50.00 securely');
});

it('emails a refund receipt to the renter', function () {
    $r = managedBooking($this);
    app(Refunds::class)->refund($r->payments()->first(), 1000, 'Cooler removed', $this->manager);

    expect(emailsSent(EmailKind::RefundIssued))->toHaveCount(1)
        ->and(emailsSent(EmailKind::RefundIssued)->first()->message->heading)->toBe('We refunded $10.00');
});

it('sends the deposit hold, the charges and trip complete emails around the return', function () {
    $r = managedBooking($this);
    setPolicy('money.deposit_default_cents', 25000);
    $deposit = app(Deposits::class)->place($r->fresh(), $this->manager);
    expect(emailsSent(EmailKind::DepositHoldPlaced))->toHaveCount(1);

    $r->update(['status' => ReservationStatus::Returned]);
    $r->lines()->create(['kind' => 'fuel', 'stage' => 'return', 'label' => 'Fuel · 1/2 tank down', 'quantity' => 1, 'amount_cents' => 2475]);
    app(Deposits::class)->settle($deposit->fresh(), $this->manager);

    expect(emailsSent(EmailKind::AdditionalCharges))->toHaveCount(1)->and(emailsSent(EmailKind::TripComplete))->toHaveCount(1)
        ->and(emailsSent(EmailKind::TripComplete)->first()->message->rows[2])->toBe(['Kept for charges', '$24.75']);
});

it('does not send the same once-only email twice and logs failures without breaking the step', function () {
    $r = managedBooking($this);
    $emails = app(Emails::class);
    expect($emails->send(EmailKind::PickupReminder, $r, once: 'tomorrow'))->toHaveCount(1)
        ->and($emails->send(EmailKind::PickupReminder, $r, once: 'tomorrow'))->toBe([]);

    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 9, 'mail.mailers.smtp.timeout' => 1]);
    Mail::swap(new MailManager(app()));   // a real mailer whose server is down
    $logs = $emails->send(EmailKind::PaymentReceipt, $r);
    expect($logs[0]->status)->toBe('failed')->and($logs[0]->error)->not->toBeEmpty();
});

it('sends the pickup reminder the day before and the agreement email within three days, once each', function () {
    $r = managedBooking($this, pickup: '2027-06-11 10:00', return: '2027-06-14 10:00');

    $this->travelTo(LocalTime::toUtc('2027-06-08 12:00'));
    $this->artisan('emails:reminders')->assertSuccessful();
    expect(emailsSent(EmailKind::AgreementReady))->toHaveCount($r->agreements()->exists() ? 1 : 0)->and(emailsSent(EmailKind::PickupReminder))->toHaveCount(0);

    $this->travelTo(LocalTime::toUtc('2027-06-10 09:00'));
    $this->artisan('emails:reminders')->assertSuccessful();
    $this->artisan('emails:reminders')->assertSuccessful();
    expect(emailsSent(EmailKind::PickupReminder))->toHaveCount(1)
        ->and(emailsSent(EmailKind::PickupReminder)->first()->message->heading)->toBe('See you tomorrow at 10:00 AM');
});

it('shows the website logo at the top of every HTML email, linked, not attached', function () {
    managedBooking($this);

    expect(EmailLog::where('kind', 'c01')->first()->html)->toContain('src="'.asset('images/email-logo.png').'"')->toContain('alt="Destin Rent A Car"')
        ->and(collect(EmailLog::where('kind', 'c01')->first()->attachments)->filter(fn ($n) => str_ends_with($n, '.png')))->toBeEmpty();
});

/* QA BUG-09: the three staff alerts (S03 payment failed, S04 deposit expiring, S05 dispute opened). */

it('tells owners and managers when an off-session charge is declined (S03)', function () {
    $r = managedBooking($this);
    $this->gateway->nextCharge = 'declined';

    app(StaffEdits::class)->addCharge($r, 'Lost key fob', 8500, $this->manager);

    $s03 = emailsSent(EmailKind::StaffPaymentFailed);
    expect($s03)->toHaveCount(2)
        ->and($s03->pluck('to.0.address')->all())->toEqualCanonicalizing(['owner@example.com', 'manager@example.com'])
        ->and($s03->first()->message->subject)->toBe('Charge failed on #'.$r->number.' · $85.00')
        ->and($s03->first()->message->rows)->toContain(['Card', 'Visa •• 4242'])->toContain(['Reason', 'card_declined'])
        ->and($s03->first()->message->intro)->toBe('A charge added in the workspace was declined. Send the renter a pay link.')
        ->and($s03->first()->message->buttonLabel)->toBe('Open payments');
    expect(EmailLog::where('kind', 's03')->first()->html)->toContain('Charge failed')->not->toContain('4242424242424242');
});

it('warns once when a deposit hold will lapse while the car is out (S04)', function () {
    $r = managedBooking($this);
    setPolicy('money.deposit_default_cents', 25000);
    setPolicy('money.long_rental_deposit', null);
    $deposit = app(Deposits::class)->place($r->fresh(), $this->manager);
    $r->update(['status' => ReservationStatus::CheckedOut]);
    $deposit->update(['expires_at' => now()->addHours(12)]);

    app(Deposits::class)->runDue();
    app(Deposits::class)->runDue();

    $s04 = emailsSent(EmailKind::StaffDepositExpiring);
    expect($s04)->toHaveCount(2)
        ->and($s04->first()->message->subject)->toBe('Deposit hold expiring on #'.$r->number)
        ->and($s04->first()->message->heading)->toBe('Hold expires '.LocalTime::format(now()->addHours(12), 'M j, g:i A'))
        ->and($s04->first()->message->rows)->toContain(['Hold', '$250.00'])->toContain(['Card', 'Visa •• 4242']);
    expect(EmailLog::where('kind', 's04')->count())->toBe(2);   // one per staff member, once
});

it('tells owners and managers about a dispute with the deadline (S05)', function () {
    $r = managedBooking($this);
    $pi = $r->payments()->first()->stripe_payment_intent_id;
    $event = StripeEvent::create(['stripe_id' => 'evt_dispute_1', 'type' => 'charge.dispute.created', 'object_id' => 'dp_1', 'payload' => [
        'data' => ['object' => ['id' => 'dp_1', 'payment_intent' => $pi, 'amount' => 32250, 'reason' => 'product_not_received',
            'evidence_details' => ['due_by' => LocalTime::toUtc('2027-06-20 22:59')->getTimestamp()]]],
    ]]);

    ProcessStripeEvent::dispatchSync($event->id);
    ProcessStripeEvent::dispatchSync($event->id);   // a repeat changes nothing

    $s05 = emailsSent(EmailKind::StaffDisputeOpened);
    expect($s05)->toHaveCount(2)
        ->and($s05->first()->message->subject)->toBe('Dispute opened on #'.$r->number)
        ->and($s05->first()->message->heading)->toBe('Dispute · $322.50')
        ->and($s05->first()->message->rows)->toBe([['Booking', '#'.$r->number], ['Reason', 'Product not received'], ['Respond by', 'Jun 20, 2027']]);
    expect(emailsSent(EmailKind::StaffDisputeOpened)->pluck('to.0.address')->all())->not->toContain('counter@example.com');
});

it('asks for a Google review after a good return, only once the agency sets the review link (SEO phase 2)', function () {
    setPolicy('money.deposit_default_cents', 25000);
    $returnAndSettle = function () {
        $r = managedBooking($this);
        $deposit = app(Deposits::class)->place($r->fresh(), $this->manager);
        $r->update(['status' => ReservationStatus::Returned]);
        app(Deposits::class)->settle($deposit->fresh(), $this->manager);

        return $r;
    };

    $returnAndSettle();
    expect(emailsSent(EmailKind::ReviewRequest))->toHaveCount(0)
        ->and(emailsSent(EmailKind::TripComplete)->first()->message->secondaryUrl)->toBeNull();

    setPolicy('business.google_review_url', 'https://g.page/r/destin-review/review');
    $r = $returnAndSettle();
    $sent = emailsSent(EmailKind::ReviewRequest);
    $html = view('mail.booking', ['m' => $sent->first()->message, 'staff' => false, 'business' => app(BusinessIdentity::class)])->render();

    expect($sent)->toHaveCount(1)
        ->and($sent->first()->message->buttonUrl)->toBe('https://g.page/r/destin-review/review?utm_source=email&utm_medium=email&utm_campaign=review_request')
        ->and($html)->toContain('Leave a Google review');

    // Settling again never asks twice.
    app(BookingNotifier::class)->depositSettled($r->deposits()->first());
    expect(emailsSent(EmailKind::ReviewRequest))->toHaveCount(1);
});

it('does not ask for a review when the return had charges', function () {
    setPolicy('money.deposit_default_cents', 25000);
    setPolicy('business.google_review_url', 'https://g.page/r/destin-review/review');
    $r = managedBooking($this);
    $deposit = app(Deposits::class)->place($r->fresh(), $this->manager);
    $r->update(['status' => ReservationStatus::Returned]);
    $deposit->forceFill(['kept_cents' => 5000])->save();
    app(BookingNotifier::class)->depositSettled($deposit->fresh());

    expect(emailsSent(EmailKind::TripComplete))->toHaveCount(1)
        ->and(emailsSent(EmailKind::ReviewRequest))->toHaveCount(0);
});
