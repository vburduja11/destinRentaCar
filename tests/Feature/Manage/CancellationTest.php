<?php

use App\Domain\Deposits\Deposits;
use App\Domain\Deposits\DepositStatus;
use App\Domain\Manage\Cancellation;
use App\Domain\Reservations\ReservationStatus;
use App\Support\LocalTime;
use Illuminate\Validation\ValidationException;

/* Figma 06 + rule 10: the refund is shown before the renter confirms; nothing invented while rule 10 is empty. */

beforeEach(function () {
    paymentsWorld($this);
    $this->reservation = managedBooking($this);
    $this->cancellation = app(Cancellation::class);
});

it('does not offer online cancellation while rule 10 is not set', function () {
    $q = $this->cancellation->quote($this->reservation);

    expect($q->blocked)->toBe('We cannot work out your refund online yet. Call us to cancel.')
        ->and(fn () => $this->cancellation->cancel($this->reservation))->toThrow(ValidationException::class);
});

it('refunds everything inside the free window', function () {
    setPolicy('booking.free_cancellation_hours', 48);
    setPolicy('booking.late_cancellation_refund_bps', 5000);
    $paid = $this->reservation->total_cents;

    $q = $this->cancellation->cancel($this->reservation, 'Plans changed');
    $r = $this->reservation->fresh();

    expect($q->free)->toBeTrue()->and($q->refundCents)->toBe($paid)->and($q->feeCents)->toBe(0)
        ->and($r->status)->toBe(ReservationStatus::Cancelled)
        ->and($r->cancel_reason)->toBe('Plans changed')
        ->and((int) $r->refunds()->sum('amount_cents'))->toBe($paid)
        ->and($r->balanceCents())->toBe(0);
});

it('refunds the rule 10 share after the free window and releases a deposit hold', function () {
    setPolicy('booking.free_cancellation_hours', 48);
    setPolicy('booking.late_cancellation_refund_bps', 5000);
    setPolicy('money.deposit_default_cents', 25000);
    $deposit = app(Deposits::class)->place($this->reservation);
    $this->travelTo(LocalTime::toUtc('2027-06-10 12:00'));
    $paid = $this->reservation->total_cents;

    $q = $this->cancellation->quote($this->reservation);
    expect($q->free)->toBeFalse()->and($q->refundCents)->toBe((int) round($paid / 2))->and($q->feeCents)->toBe($paid - (int) round($paid / 2));

    $this->cancellation->cancel($this->reservation);
    expect($deposit->fresh()->status)->toBe(DepositStatus::Released);
});

it('cannot cancel online once the trip has started', function () {
    $this->reservation->update(['status' => ReservationStatus::CheckedOut]);

    expect($this->cancellation->quote($this->reservation)->blocked)->toBe('This booking can no longer be cancelled online. Call us and we will help.');
});
