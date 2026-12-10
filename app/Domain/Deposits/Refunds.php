<?php

namespace App\Domain\Deposits;

use App\Domain\Emails\BookingNotifier;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentStatus;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Refunds on card payments, full or part, reason required (spec §10). A refund on a booking also
 * lowers what the booking costs by the same amount, so the balance stays right everywhere.
 */
final class Refunds
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    /** What can still go back on this payment. */
    public function refundable(Payment $payment): int
    {
        if ($payment->status !== PaymentStatus::Succeeded || $payment->method !== 'card' || $payment->stripe_payment_intent_id === null) {
            return 0;
        }
        $sent = (int) $payment->refunds()->whereIn('status', [RefundStatus::Pending, RefundStatus::Succeeded])->sum('amount_cents');

        return max(0, $payment->amount_cents - $sent);
    }

    /**
     * @param  bool  $lowersPrice  false when the booking total was already lowered (a shorter trip): no extra line
     */
    public function refund(Payment $payment, int $cents, string $reason, ?User $by = null, bool $lowersPrice = true): Refund
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Write why the money goes back.']);
        }

        return DB::transaction(function () use ($payment, $cents, $reason, $by, $lowersPrice) {
            $payment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $left = $this->refundable($payment);
            if ($left === 0) {
                throw ValidationException::withMessages(['amount' => 'Nothing left to refund on this payment.']);
            }
            if ($cents < 1 || $cents > $left) {
                throw ValidationException::withMessages(['amount' => 'Enter an amount up to '.Money::format($left).'.']);
            }

            $n = $payment->refunds()->count() + 1;
            $key = 'pay:'.$payment->id.':refund:'.$n;
            $result = $this->gateway->refund((string) $payment->stripe_payment_intent_id, $cents, $key, [
                'booking' => (string) ($payment->reservation !== null ? $payment->reservation->number : $payment->hold?->booking_number),
                'purpose' => 'refund',
                'environment' => (string) app()->environment(),
            ]);
            $status = RefundStatus::fromStripe($result->status);

            $refund = $payment->refunds()->create([
                'reservation_id' => $payment->reservation_id,
                'amount_cents' => $cents,
                'reason' => mb_substr($reason, 0, 255),
                'status' => $status,
                'idempotency_key' => $key,
                'stripe_refund_id' => $result->id,
                'failure_reason' => $result->failureReason,
                'created_by' => $by?->id,
                'refunded_at' => $status === RefundStatus::Succeeded ? now() : null,
            ]);

            if ($payment->reservation !== null && $lowersPrice) {
                $payment->reservation->lines()->create([
                    'kind' => 'other', 'stage' => 'adjustment', 'label' => 'Refund · '.mb_substr($reason, 0, 200),
                    'quantity' => 1, 'amount_cents' => -$cents, 'created_by' => $by?->id,
                ]);
                activity()->performedOn($payment->reservation)->causedBy($by)->log('Refund '.Money::format($cents).' · '.$reason);
            }
            if ($payment->needs_refund && $this->refundable($payment) === 0) {
                $payment->update(['needs_refund' => false]);
            }
            if ($status === RefundStatus::Succeeded) {
                app(BookingNotifier::class)->refunded($refund);
            }

            return $refund;
        });
    }

    /**
     * Sends money back across the card payments, newest first, until the amount is covered.
     *
     * @return list<Refund>
     */
    public function refundBooking(Reservation $reservation, int $cents, string $reason, ?User $by = null, bool $lowersPrice = true): array
    {
        $done = [];
        $payments = $reservation->payments()->where('status', PaymentStatus::Succeeded)->where('method', 'card')->latest('id')->get();
        foreach ($payments as $payment) {
            if ($cents <= 0) {
                break;
            }
            $part = min($cents, $this->refundable($payment));
            if ($part > 0) {
                $done[] = $this->refund($payment, $part, $reason, $by, $lowersPrice);
                $cents -= $part;
            }
        }

        return $done;
    }

    /** refund.updated / refund.failed: Stripe has the final word on a refund's state. */
    public function refresh(string $stripeRefundId): ?Refund
    {
        $refund = Refund::query()->firstWhere('stripe_refund_id', $stripeRefundId);
        if ($refund === null) {
            return null;
        }
        $result = $this->gateway->retrieveRefund($stripeRefundId);
        $status = RefundStatus::fromStripe($result->status);

        DB::transaction(function () use ($refund, $status, $result) {
            $was = $refund->status;
            $refund->update([
                'status' => $status,
                'failure_reason' => $result->failureReason,
                'refunded_at' => $status === RefundStatus::Succeeded ? ($refund->refunded_at ?? now()) : $refund->refunded_at,
            ]);
            // A refund that failed did not lower the price after all: take the adjustment back.
            if ($was->counts() && ! $status->counts() && $refund->reservation !== null) {
                $refund->reservation->lines()->create([
                    'kind' => 'other', 'stage' => 'adjustment', 'label' => 'Refund failed · '.mb_substr($refund->reason, 0, 200),
                    'quantity' => 1, 'amount_cents' => $refund->amount_cents,
                ]);
                activity()->performedOn($refund->reservation)->log('Refund failed at the bank: '.($result->failureReason ?? 'no reason given'));
            }
            if ($status === RefundStatus::Succeeded) {
                app(BookingNotifier::class)->refunded($refund);
            }
        });

        return $refund;
    }
}
