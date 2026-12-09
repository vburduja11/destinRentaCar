<?php

namespace App\Domain\Payments;

use App\Models\Customer;
use App\Models\Payment;
use App\Models\ReservationHold;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Booking step 6: one card pays the full total (no partial payments). The card is saved off-session,
 * with the renter's consent from the review step, for the deposit and after-return charges.
 * Nothing is booked here: PaymentRecorder turns the hold into a reservation once Stripe says it is paid.
 */
final class Checkout
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly BookingNumbers $numbers,
    ) {}

    public function start(ReservationHold $hold, Renter $renter): PaymentIntentResult
    {
        return DB::transaction(function () use ($hold, $renter) {
            $hold = ReservationHold::query()->lockForUpdate()->findOrFail($hold->id);
            if (! $hold->isActive()) {
                throw ValidationException::withMessages(['hold' => 'Your hold has ended. Check the dates again to book.']);
            }

            $existing = Payment::query()->where('reservation_hold_id', $hold->id)->where('purpose', 'booking')->first();
            if ($existing?->stripe_payment_intent_id !== null) {
                return $this->gateway->retrievePaymentIntent($existing->stripe_payment_intent_id);
            }

            $customer = $this->customer($renter);
            $hold->booking_number ??= $this->numbers->next();
            $hold->customer_id = $customer->id;
            $hold->save();

            // Booking numbers restart when a database starts over (staging resets, a second environment on
            // the same Stripe account); the hold's UUID never repeats, so the key is unique everywhere.
            $key = "res:{$hold->booking_number}:booking:1:{$hold->token}";
            $intent = $this->gateway->createPaymentIntent(
                amountCents: $hold->total_cents,
                idempotencyKey: $key,
                metadata: ['booking_number' => (string) $hold->booking_number, 'purpose' => 'booking', 'environment' => (string) app()->environment()],
                customerId: $customer->stripe_customer_id,
                saveCard: true,
            );

            Payment::create([
                'reservation_hold_id' => $hold->id,
                'customer_id' => $customer->id,
                'purpose' => 'booking',
                'method' => 'card',
                'status' => PaymentStatus::Pending,
                'amount_cents' => $hold->total_cents,
                'idempotency_key' => $key,
                'stripe_payment_intent_id' => $intent->id,
            ]);

            return $intent;
        });
    }

    /** One customer per email, with one Stripe Customer. */
    private function customer(Renter $renter): Customer
    {
        $customer = Customer::query()->lockForUpdate()->firstWhere('email', $renter->email)
            ?? Customer::create(['name' => $renter->name, 'email' => $renter->email, 'phone' => $renter->phone]);

        if ($customer->stripe_customer_id === null) {
            $key = "customer:{$customer->id}:".$customer->created_at?->getTimestamp();
            $customer->stripe_customer_id = $this->gateway->createCustomer($customer->name, $customer->email, $customer->phone, $key);
            $customer->save();
        }

        return $customer;
    }
}
