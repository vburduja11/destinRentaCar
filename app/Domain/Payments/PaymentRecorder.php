<?php

namespace App\Domain\Payments;

use App\Domain\Delivery\Place;
use App\Domain\Emails\BookingNotifier;
use App\Domain\Input\Names;
use App\Domain\Reservations\AvailabilityService;
use App\Domain\Reservations\BookingFromHold;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Reservations\TripRequest;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationHold;
use App\Models\VehicleClass;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The one place a Stripe result changes our records. Called from the return page and from the
 * webhook, whichever comes first; safe to call twice (rows locked, outcome stored).
 * Always given what the server fetched from Stripe, never what the browser said.
 */
final class PaymentRecorder
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly BookingFromHold $fromHold,
        private readonly BookingNotifier $notifier,
        private readonly BalancePayments $balances,
    ) {}

    /** Marks the payment paid and, for a booking payment, turns its hold into a confirmed reservation. */
    public function succeeded(PaymentIntentResult $intent): ?Reservation
    {
        if (! $intent->succeeded()) {
            return null;
        }

        return DB::transaction(function () use ($intent) {
            $payment = Payment::query()->lockForUpdate()->firstWhere('stripe_payment_intent_id', $intent->id);
            if ($payment === null) {
                return null;
            }

            if ($payment->status !== PaymentStatus::Succeeded) {
                $payment->fill([
                    'status' => PaymentStatus::Succeeded,
                    'paid_at' => now(),
                    'failure_code' => null,
                    'stripe_payment_method_id' => $intent->paymentMethodId,
                    'card_brand' => $intent->card?->brand,
                    'card_last4' => $intent->card?->last4,
                    'card_exp_month' => $intent->card?->expMonth,
                    'card_exp_year' => $intent->card?->expYear,
                    'card_funding' => $intent->card?->funding,
                ])->save();
            }

            if ($payment->reservation_id !== null) {
                $this->checkCardName($payment->reservation, $intent);
                // A balance paid by pay link or on the counter iPad: the booking is confirmed once nothing is owed.
                $reservation = $payment->purpose === 'balance' ? $this->balances->settle($payment->reservation) : $payment->reservation;
                if ($payment->purpose === 'balance') {
                    $this->notifier->paid($payment);
                }

                return $reservation;
            }
            if ($payment->purpose !== 'booking' || $payment->needs_refund || $payment->reservation_hold_id === null) {
                return null;
            }

            $reservation = $this->book($payment);
            if ($reservation !== null) {
                $this->checkCardName($reservation, $intent);
            }

            return $reservation;
        });
    }

    /** fix/input-validation: a card in another name than the renter or a driver is flagged for staff, never refused. */
    private function checkCardName(Reservation $r, PaymentIntentResult $intent): void
    {
        $holder = $intent->card?->holderName;
        if (blank($holder)) {
            return;
        }
        $people = collect([$r->customer?->name])->merge($r->drivers()->pluck('name'))->filter();
        if ($people->contains(fn ($name) => Names::matches($holder, $name))) {
            return;
        }
        $r->update(['review_flags' => array_values(array_unique([...($r->review_flags ?? []), 'card_name']))]);
        activity()->performedOn($r)->log('Card name does not match the renter or a driver');
    }

    public function failed(PaymentIntentResult $intent): void
    {
        DB::transaction(function () use ($intent) {
            $payment = Payment::query()->lockForUpdate()->firstWhere('stripe_payment_intent_id', $intent->id);
            if ($payment !== null && $payment->status === PaymentStatus::Pending) {
                $payment->update(['status' => PaymentStatus::Failed, 'failure_code' => $intent->declineCode]);
            }
        });
    }

    private function book(Payment $payment): ?Reservation
    {
        $hold = ReservationHold::query()->lockForUpdate()->findOrFail($payment->reservation_hold_id);
        VehicleClass::query()->whereKey($hold->vehicle_class_id)->lockForUpdate()->firstOrFail();

        // A hold that ran out before the money arrived: book only if the car is still free.
        if (! $hold->isActive() && ! $this->availability->fits($this->trip($hold), $hold->id)) {
            $payment->update(['needs_refund' => true]);
            activity()->performedOn($payment)->log('Paid after the hold ended and the car was taken: refund to send.');

            return null;
        }

        $reservation = $this->fromHold->create($hold, ReservationStatus::Confirmed, 'web');
        $payment->update(['reservation_id' => $reservation->id]);
        $this->notifier->booked($reservation);

        return $reservation;
    }

    private function trip(ReservationHold $hold): TripRequest
    {
        $trip = $hold->trip;

        return new TripRequest(
            $hold->vehicleClass,
            CarbonImmutable::instance($hold->pickup_at),
            CarbonImmutable::instance($hold->return_at),
            Place::fromArray($trip['pickup_place']),
            Place::fromArray($trip['return_place']),
            $hold->addons()->pluck('quantity', 'addon_id')->map(fn ($q) => (int) $q)->all(),
            (int) ($trip['additional_drivers'] ?? 0),
            (bool) ($trip['under_25'] ?? false),
        );
    }
}
