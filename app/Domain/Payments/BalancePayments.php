<?php

namespace App\Domain\Payments;

use App\Domain\Reservations\ReservationStatus;
use App\Models\Payment;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What is still owed on a booking, paid in full by one card (no partial payments): from the pay link the
 * renter gets by email, or on the counter iPad. Phone bookings stay "Awaiting payment" until this is paid.
 */
final class BalancePayments
{
    public function __construct(private readonly PaymentGateway $gateway, private readonly Customers $customers) {}

    public function owed(Reservation $reservation): int
    {
        return max(0, $reservation->balanceCents());
    }

    /** The Payment Element's intent for the full amount owed; the same one again while it is still open. */
    public function start(Reservation $reservation): PaymentIntentResult
    {
        return DB::transaction(function () use ($reservation) {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if (in_array($reservation->status, [ReservationStatus::Cancelled, ReservationStatus::NoShow, ReservationStatus::Closed], true)) {
                throw ValidationException::withMessages(['pay' => 'This booking is closed. Nothing can be paid on it.']);
            }
            $owed = $this->owed($reservation);
            if ($owed === 0) {
                throw ValidationException::withMessages(['pay' => 'Nothing is owed on this booking.']);
            }

            $open = $reservation->payments()->where('purpose', 'balance')->where('status', PaymentStatus::Pending)->latest('id')->first();
            if ($open?->stripe_payment_intent_id !== null) {
                $intent = $this->gateway->retrievePaymentIntent($open->stripe_payment_intent_id);
                if ($open->amount_cents === $owed && in_array($intent->status, ['requires_payment_method', 'requires_confirmation', 'requires_action'], true)) {
                    return $intent;
                }
                $this->gateway->cancel($open->stripe_payment_intent_id, $open->idempotency_key.':cancel');
                $open->update(['status' => PaymentStatus::Canceled]);
            }

            $customer = $this->customers->withStripe($reservation->customer()->lockForUpdate()->firstOrFail());
            $n = $reservation->payments()->where('purpose', 'balance')->count() + 1;
            $key = "res:{$reservation->number}:balance:{$n}:{$owed}";
            $intent = $this->gateway->createPaymentIntent(
                amountCents: $owed,
                idempotencyKey: $key,
                metadata: ['booking_number' => (string) $reservation->number, 'purpose' => 'balance', 'environment' => (string) app()->environment()],
                customerId: $customer->stripe_customer_id,
                saveCard: true,
            );

            Payment::create([
                'reservation_id' => $reservation->id,
                'customer_id' => $customer->id,
                'purpose' => 'balance',
                'method' => 'card',
                'status' => PaymentStatus::Pending,
                'amount_cents' => $owed,
                'idempotency_key' => $key,
                'stripe_payment_intent_id' => $intent->id,
            ]);

            return $intent;
        });
    }

    /** After Stripe says paid: an "Awaiting payment" booking with nothing owed becomes Confirmed. */
    public function settle(Reservation $reservation): Reservation
    {
        if ($reservation->status === ReservationStatus::PendingPayment && $this->owed($reservation) === 0) {
            $reservation->update(['status' => ReservationStatus::Confirmed]);
            activity()->performedOn($reservation)->log('Paid in full: booking confirmed');
        }

        return $reservation;
    }
}
