<?php

use App\Domain\Deposits\Deposits;
use App\Domain\Deposits\Refunds;
use App\Domain\Drivers\DriverReview;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Emails\EmailKind;
use App\Domain\Emails\Emails;
use App\Domain\Manage\PayLinks;
use App\Domain\Payments\PaymentRecorder;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Settings\BusinessIdentity;
use App\Mail\BookingEmail;
use App\Models\Driver;
use App\Models\EmailLog;
use App\Models\Reservation;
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

it('shows the website logo at the top of every HTML email, embedded so it shows without remote images', function () {
    managedBooking($this);
    $html = EmailLog::where('kind', 'c01')->first()->html;
    expect($html)->toContain('alt="Destin Rent A Car"')->toContain('src="data:image/png;base64,');

    Mail::swap(new MailManager(app()));
    config(['mail.default' => 'array']);
    app(Emails::class)->send(EmailKind::PaymentReceipt, Reservation::first());
    $sent = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    expect($sent->getHtmlBody())->toContain('src="cid:')
        ->and(collect($sent->getAttachments())->map(fn ($a) => $a->getContentType())->all())->toContain('image/png');
});
