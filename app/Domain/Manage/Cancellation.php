<?php

namespace App\Domain\Manage;

use App\Domain\Deposits\Deposits;
use App\Domain\Deposits\DepositStatus;
use App\Domain\Deposits\Refunds;
use App\Domain\Deposits\RefundStatus;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Settings\Policy;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancel from Manage My Booking (Figma 06). The refund is worked out from rule 10 only and shown
 * before the renter confirms. While rule 10 is not set, cancelling online is not offered.
 */
final class Cancellation
{
    public function __construct(private readonly Policy $policy, private readonly Refunds $refunds, private readonly Deposits $deposits) {}

    public function quote(Reservation $reservation): CancelQuote
    {
        $paid = $this->paid($reservation);
        if (! in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::PendingPayment], true) || $reservation->pickup_at->isPast()) {
            return new CancelQuote($paid, 0, 0, 'This booking can no longer be cancelled online. Call us and we will help.');
        }
        if ($paid === 0) {
            return new CancelQuote(0, 0, 0, free: true);
        }

        $freeHours = $this->policy->get('booking.free_cancellation_hours');
        $lateBps = $this->policy->get('booking.late_cancellation_refund_bps');
        if (! is_int($freeHours) || ! is_int($lateBps)) {
            return new CancelQuote($paid, 0, 0, 'We cannot work out your refund online yet. Call us to cancel.');
        }

        $free = now()->diffInMinutes($reservation->pickup_at, false) >= $freeHours * 60;
        $refund = $free ? $paid : (int) round($paid * $lateBps / 10000, 0, PHP_ROUND_HALF_UP);

        return new CancelQuote($paid, $paid - $refund, $refund, free: $free);
    }

    /**
     * Staff cancelling (Figma A05 "Cancel booking"): the same rule 10 refund. While rule 10 is not set,
     * staff may still cancel; no refund goes automatically and they send one from Payments if due.
     */
    public function staffQuote(Reservation $reservation): CancelQuote
    {
        $q = $this->quote($reservation);
        $started = ! in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::PendingPayment], true) || $reservation->pickup_at->isPast();
        if ($q->blocked !== null && ! $started) {
            return new CancelQuote($q->paidCents, 0, 0, manualRefund: true);
        }

        return $started ? new CancelQuote($q->paidCents, 0, 0, 'Only a booking that has not started can be cancelled.') : $q;
    }

    public function cancel(Reservation $reservation, ?string $reason = null, ?User $by = null): CancelQuote
    {
        return DB::transaction(function () use ($reservation, $reason, $by) {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $quote = $by !== null ? $this->staffQuote($reservation) : $this->quote($reservation);
            if ($quote->blocked !== null) {
                throw ValidationException::withMessages(['cancel' => $quote->blocked]);
            }

            if ($quote->refundCents > 0) {
                $this->refunds->refundBooking($reservation, $quote->refundCents, 'Cancelled'.($reason ? ': '.$reason : ''), $by);
            }
            foreach ($reservation->deposits()->whereIn('status', DepositStatus::open())->get() as $deposit) {
                $this->deposits->release($deposit, $by, 'Booking cancelled');
            }
            $reservation->deposits()->where('status', DepositStatus::Scheduled)->update(['status' => DepositStatus::Released, 'settle_reason' => 'Booking cancelled']);

            $reservation->update(['status' => ReservationStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => $reason !== null ? mb_substr($reason, 0, 255) : null]);
            activity()->performedOn($reservation)->causedBy($by)->log('Booking cancelled'.($by === null ? ' online' : '').($reason ? ': '.$reason : ''));

            return $quote;
        });
    }

    /** Money in so far (not the deposit), less what already went back. */
    private function paid(Reservation $reservation): int
    {
        $in = (int) $reservation->payments()->where('status', PaymentStatus::Succeeded)->where('purpose', '!=', 'deposit')->sum('amount_cents');
        $out = (int) $reservation->refunds()->whereIn('status', [RefundStatus::Pending, RefundStatus::Succeeded])->sum('amount_cents');

        return max(0, $in - $out);
    }
}
