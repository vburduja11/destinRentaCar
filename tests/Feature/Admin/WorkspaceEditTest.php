<?php

use App\Domain\Deposits\Deposits;
use App\Domain\Deposits\DepositStatus;
use App\Domain\Emails\EmailKind;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Reservations\StaffEdits;
use App\Filament\Pages\ReservationWorkspace;
use App\Mail\BookingEmail;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| QA BUG-08: the workspace "Edit" group (Figma A05): change dates, extend, add charge, resend confirmation
| and mark no-show (rule 10's no-show refund). Every money change is charged or refunded in full when saved.
*/

beforeEach(function () {
    paymentsWorld($this);
    Mail::fake();
    setPolicy('money.deposit_default_cents', 25000);
    $this->r = managedBooking($this);
    $this->paid = $this->r->total_cents;
    $this->edits = app(StaffEdits::class);
    $this->actingAs($this->clerk = manager());
});

it('shows the Edit group in the workspace header', function () {
    Livewire::test(ReservationWorkspace::class, ['number' => $this->r->number])
        ->assertSeeInOrder(['Edit', 'Change dates', 'Extend', 'Add charge', 'Resend confirmation', 'Mark no-show']);
});

it('changes the dates from the workspace and charges the difference in full on the saved card', function () {
    Livewire::test(ReservationWorkspace::class, ['number' => $this->r->number])
        ->set('editPickup', '2027-06-11T10:00')->set('editReturn', '2027-06-15T10:00')
        ->call('changeDates')->assertHasNoErrors()->assertNotified();

    $r = $this->r->fresh();
    expect($r->days)->toBe(4)
        ->and(LocalTime::format($r->return_at, 'M j g:i A'))->toBe('Jun 15 10:00 AM')
        ->and($r->balanceCents())->toBe(0)
        ->and($r->payments()->where('purpose', 'change')->sole()->status)->toBe(PaymentStatus::Succeeded)
        ->and($this->gateway->requests[$r->payments()->where('purpose', 'change')->sole()->idempotency_key]['off_session'])->toBeTrue()
        ->and(Activity::query()->where('subject_id', $r->id)->where('causer_id', $this->clerk->id)->where('description', 'like', 'Dates changed by staff%')->exists())->toBeTrue();
});

it('extends the return only, keeping the pickup', function () {
    $this->edits->extend($this->r, LocalTime::toUtc('2027-06-16 10:00'), $this->clerk);

    $r = $this->r->fresh();
    expect(LocalTime::format($r->pickup_at, 'M j g:i A'))->toBe('Jun 11 10:00 AM')
        ->and(LocalTime::format($r->return_at, 'M j g:i A'))->toBe('Jun 16 10:00 AM')
        ->and($r->days)->toBe(5);

    expect(fn () => $this->edits->extend($r, LocalTime::toUtc('2027-06-15 10:00'), $this->clerk))
        ->toThrow(ValidationException::class, 'Pick a return after the current one');
});

it('adds a charge and takes it in full on the saved card', function () {
    Livewire::test(ReservationWorkspace::class, ['number' => $this->r->number])
        ->set('chargeLabel', 'Lost key fob')->set('chargeAmount', '85.00')
        ->call('addCharge')->assertHasNoErrors()->assertNotified('Charged $85.00 · Lost key fob');

    $r = $this->r->fresh();
    $line = $r->lines()->where('label', 'Lost key fob')->sole();
    $payment = $r->payments()->where('purpose', 'extra_charge')->sole();
    expect($line->amount_cents)->toBe(8500)->and($line->stage)->toBe('adjustment')
        ->and($payment->amount_cents)->toBe(8500)->and($payment->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->idempotency_key)->toBe('res:'.$r->number.':charge:'.$line->id)
        ->and($r->balanceCents())->toBe(0)
        ->and(Activity::query()->where('subject_id', $r->id)->where('description', 'Charge added · Lost key fob · $85.00')->exists())->toBeTrue();
});

it('keeps the charge owed and says so when the card is declined', function () {
    $this->gateway->nextCharge = 'declined';

    $payment = $this->edits->addCharge($this->r, 'Smoking clean-up', 25000, $this->clerk);

    expect($payment->status)->toBe(PaymentStatus::Failed)->and($this->r->fresh()->balanceCents())->toBe(25000);
});

it('refuses a charge with no description or amount', function () {
    expect(fn () => $this->edits->addCharge($this->r, ' ', 1000, $this->clerk))->toThrow(ValidationException::class, 'Say what the charge is for.')
        ->and(fn () => $this->edits->addCharge($this->r, 'Fob', 0, $this->clerk))->toThrow(ValidationException::class, 'Enter an amount above $0.');
});

it('resends the booking confirmation even though it was sent before', function () {
    Livewire::test(ReservationWorkspace::class, ['number' => $this->r->number])
        ->call('resendConfirmation')->assertNotified('Confirmation sent to jordan.a.reyes@example.com')
        ->call('resendConfirmation');

    Mail::assertSent(BookingEmail::class, fn (BookingEmail $m) => $m->kind === EmailKind::BookingConfirmed && $m->hasTo('jordan.a.reyes@example.com'));
    expect(Activity::query()->where('subject_id', $this->r->id)->where('description', 'Confirmation resent')->count())->toBe(2);
});

it('marks a no-show only after the pickup time', function () {
    setPolicy('booking.no_show_refund_bps', 2500);

    expect(fn () => $this->edits->markNoShow($this->r, $this->clerk))
        ->toThrow(ValidationException::class, 'Only after the pickup time can a booking be marked no-show.');
});

it('marks a no-show with rule 10\'s refund and releases the deposit hold', function () {
    setPolicy('booking.no_show_refund_bps', 2500);
    $this->travelTo(LocalTime::toUtc('2027-06-11 13:00'));
    $hold = app(Deposits::class)->place($this->r, $this->clerk);

    Livewire::test(ReservationWorkspace::class, ['number' => $this->r->number])
        ->call('markNoShow')->assertNotified('Marked no-show · '.Money::format((int) round($this->paid / 4, 0, PHP_ROUND_HALF_UP)).' refunded (rule 10)');

    $r = $this->r->fresh();
    expect($r->status)->toBe(ReservationStatus::NoShow)
        ->and((int) $r->refunds()->sum('amount_cents'))->toBe((int) round($this->paid / 4, 0, PHP_ROUND_HALF_UP))
        ->and($hold->fresh()->status)->toBe(DepositStatus::Released)
        ->and(Activity::query()->where('subject_id', $r->id)->where('description', 'Marked no-show (rule 10: 25% refunded)')->exists())->toBeTrue();
});

it('asks for rule 10\'s no-show refund before marking a no-show', function () {
    $this->travelTo(LocalTime::toUtc('2027-06-11 13:00'));

    expect(fn () => $this->edits->markNoShow($this->r, $this->clerk))
        ->toThrow(ValidationException::class, 'Set the no-show refund in rule 10 first.');
});
