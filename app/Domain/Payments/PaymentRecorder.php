<?php

namespace App\Domain\Payments;

use App\Domain\Agreements\AgreementIssuer;
use App\Domain\Delivery\Place;
use App\Domain\Deposits\Deposits;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Reservations\AvailabilityService;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Reservations\TripRequest;
use App\Models\Driver;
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
        private readonly AgreementIssuer $agreements,
        private readonly Deposits $deposits,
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
                return $payment->reservation;
            }
            if ($payment->purpose !== 'booking' || $payment->needs_refund || $payment->reservation_hold_id === null) {
                return null;
            }

            return $this->book($payment);
        });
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

        $trip = $hold->trip;
        $quote = $trip['quote'];
        $pickup = $trip['pickup_place'];
        $return = $trip['return_place'];

        $reservation = Reservation::create([
            'number' => $hold->booking_number,
            'status' => ReservationStatus::Confirmed,
            'source' => 'web',
            'customer_id' => $hold->customer_id,
            'reservation_hold_id' => $hold->id,
            'vehicle_class_id' => $hold->vehicle_class_id,
            'pickup_at' => $hold->pickup_at,
            'return_at' => $hold->return_at,
            'pickup_location_id' => $pickup['location_id'],
            'pickup_address' => $pickup['address'],
            'pickup_zip' => $pickup['zip'],
            'return_location_id' => $return['location_id'],
            'return_address' => $return['address'],
            'return_zip' => $return['zip'],
            'days' => $quote['days'],
            'subtotal_cents' => $quote['subtotal_cents'],
            'tax_cents' => $quote['tax_cents'],
            'total_cents' => $hold->total_cents,
            'quote' => $quote,
        ]);

        // Each extra keeps the amount it was priced at (the quote's addon lines, by name).
        $priced = [];
        foreach (is_array($quote['lines'] ?? null) ? $quote['lines'] : [] as $line) {
            if (is_array($line) && ($line['kind'] ?? null) === 'addon') {
                $priced[(string) $line['label']] = (int) $line['amount_cents'];
            }
        }
        foreach ($hold->addons()->with('addon')->get() as $row) {
            $reservation->addons()->create([
                'addon_id' => $row->addon_id,
                'quantity' => $row->quantity,
                'amount_cents' => $priced[$row->addon->name] ?? 0,
            ]);
        }

        // The renter's license and insurance card go to the staff queue (rule 22: checked by hand).
        $driver = $hold->driver_id !== null ? Driver::query()->find($hold->driver_id) : null;
        if ($driver !== null) {
            $driver->update(['customer_id' => $hold->customer_id, 'status' => DriverStatus::Pending, 'submitted_at' => now()]);
            $reservation->drivers()->attach($driver->id, ['role' => 'main']);
        }

        // The rental agreement (RA-…) with today's terms, to sign online or at pickup (rule 25).
        $this->agreements->issue($reservation);

        // Rule 5: a hold placed by itself (before pickup or at booking) waits in the queue; at pickup, staff place it.
        $this->deposits->schedule($reservation);

        $hold->update(['converted_at' => now()]);
        $payment->update(['reservation_id' => $reservation->id]);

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
