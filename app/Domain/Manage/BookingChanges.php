<?php

namespace App\Domain\Manage;

use App\Domain\Deposits\Refunds;
use App\Domain\Documents\DocumentFacts;
use App\Domain\Drivers\DriverStatus;
use App\Domain\Emails\BookingNotifier;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentIntentResult;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\SavedCard;
use App\Domain\Pricing\PriceQuote;
use App\Domain\Reservations\AvailabilityService;
use App\Domain\Reservations\ReservationStatus;
use App\Domain\Reservations\TripRequest;
use App\Domain\Reservations\TripRules;
use App\Domain\Settings\Policy;
use App\Models\BookingChange;
use App\Models\Driver;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes from Manage My Booking (spec §4.3): new dates or a longer trip, extras, another driver.
 * The car is re-checked and the trip re-priced with the one calculator. Changes are paid in full
 * when saved, on the card used at booking (Dec 9 decision: no partial payments); a lower price is
 * refunded. With instant changes off (rule 10), the change waits for staff as a request.
 */
final class BookingChanges
{
    public function __construct(
        private readonly PriceQuote $prices,
        private readonly AvailabilityService $availability,
        private readonly TripRules $rules,
        private readonly Policy $policy,
        private readonly PaymentGateway $gateway,
        private readonly Refunds $refunds,
    ) {}

    public function canChange(Reservation $reservation): bool
    {
        return in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true);
    }

    public function instant(): bool
    {
        return $this->policy->get('booking.instant_changes') !== false;
    }

    /** Change dates; once the car is out, only a later return (extend). */
    public function quoteDates(Reservation $reservation, CarbonImmutable $pickupAt, CarbonImmutable $returnAt): ChangeQuote
    {
        $started = $reservation->status === ReservationStatus::CheckedOut;
        if ($started) {
            $pickupAt = CarbonImmutable::instance($reservation->pickup_at);
        }
        $trip = BookingTrip::from($reservation, $pickupAt, $returnAt);
        $problems = [];
        if ($started && $returnAt->lessThanOrEqualTo($reservation->return_at)) {
            $problems[] = 'Your trip has started, so you can only move the return later.';
        }

        return $this->quote($reservation, 'dates', $trip, [
            'pickup_at' => $trip->pickupAt->toIso8601String(),
            'return_at' => $trip->returnAt->toIso8601String(),
        ], $problems, ignorePickupChecks: $started);
    }

    /**
     * Add extras (quantities on top of what is booked) and, optionally, one more driver (already saved as a draft).
     *
     * @param  array<int, int>  $more  addon id => how many more
     */
    public function quoteAdditions(Reservation $reservation, array $more, ?Driver $driver = null, bool $newDriver = false): ChangeQuote
    {
        $addons = BookingTrip::addons($reservation);
        foreach ($more as $id => $qty) {
            $addons[(int) $id] = ($addons[(int) $id] ?? 0) + max(0, (int) $qty);
        }
        $adding = $driver !== null || $newDriver;
        $trip = BookingTrip::from($reservation, addons: $addons, additionalDrivers: BookingTrip::additionalDrivers($reservation) + ($adding ? 1 : 0));
        $problems = array_filter($more) === [] && ! $adding ? ['Add an extra or a driver first.'] : [];

        return $this->quote($reservation, 'additions', $trip, [
            'addons' => array_map('intval', array_filter($more)),
            'driver_id' => $driver?->id,
        ], $problems, ignorePickupChecks: true, ignoreTimes: true);
    }

    /**
     * Saves the change: applied now when nothing is owed, else charged in full first.
     *
     * @return array{change: BookingChange, clientSecret: string|null} a client secret when the bank wants 3-D Secure
     *
     * @throws ValidationException
     */
    public function save(ChangeQuote $q): array
    {
        if (! $q->ok()) {
            throw ValidationException::withMessages(['change' => $q->problems[0]]);
        }
        $reservation = $q->reservation;

        $change = $reservation->changes()->create([
            'kind' => $q->kind,
            'status' => $this->instant() ? ChangeStatus::PendingPayment : ChangeStatus::Requested,
            'payload' => $q->payload,
            'quote' => $q->quote->toArray(),
            'old_total_cents' => $q->oldTotal(),
            'new_total_cents' => $q->newTotal(),
            'difference_cents' => $q->difference(),
        ]);
        if ($change->status === ChangeStatus::Requested) {
            activity()->performedOn($reservation)->log('Change requested online: '.$q->kind);

            return ['change' => $change, 'clientSecret' => null];
        }

        return $this->charge($change, $q, offSession: false);
    }

    /**
     * Staff approve a change the renter asked for (rule 10 instant changes off): re-checked and
     * re-priced now, then charged in full on the card from the booking, or refunded if lower.
     *
     * @throws ValidationException
     */
    public function approve(BookingChange $change, User $by): BookingChange
    {
        if ($change->status !== ChangeStatus::Requested) {
            throw ValidationException::withMessages(['change' => 'This request was already handled.']);
        }
        $reservation = $change->reservation()->firstOrFail();
        $payload = $change->payload;
        $q = $change->kind === 'dates'
            ? $this->quoteDates($reservation, CarbonImmutable::parse((string) $payload['pickup_at']), CarbonImmutable::parse((string) $payload['return_at']))
            : $this->quoteAdditions($reservation, array_map('intval', (array) ($payload['addons'] ?? [])), isset($payload['driver_id']) ? Driver::query()->find((int) $payload['driver_id']) : null);
        if (! $q->ok()) {
            throw ValidationException::withMessages(['change' => $q->problems[0]]);
        }

        $change->update([
            'status' => ChangeStatus::PendingPayment,
            'quote' => $q->quote->toArray(),
            'old_total_cents' => $q->oldTotal(),
            'new_total_cents' => $q->newTotal(),
            'difference_cents' => $q->difference(),
            'source' => 'staff',
        ]);
        activity()->performedOn($reservation)->causedBy($by)->log('Change request approved: '.($change->kind === 'dates' ? 'new dates' : 'extras or a driver'));

        // The renter is not here: the card is charged off-session; if the bank wants them, it fails and staff call.
        return $this->charge($change, $q, offSession: true)['change'];
    }

    public function decline(BookingChange $change, User $by, string $reason): BookingChange
    {
        if ($change->status !== ChangeStatus::Requested) {
            throw ValidationException::withMessages(['change' => 'This request was already handled.']);
        }
        $change->update(['status' => ChangeStatus::Canceled]);
        activity()->performedOn($change->reservation()->firstOrFail())->causedBy($by)->log('Change request declined'.(trim($reason) !== '' ? ': '.trim($reason) : ''));

        return $change;
    }

    /** @return array{change: BookingChange, clientSecret: string|null} */
    private function charge(BookingChange $change, ChangeQuote $q, bool $offSession): array
    {
        $reservation = $q->reservation;

        if ($q->difference() <= 0) {
            $this->apply($change);
            if ($q->difference() < 0) {
                $this->refunds->refundBooking($reservation, -$q->difference(), 'Trip changed online: price went down', lowersPrice: false);
            }

            return ['change' => $change->fresh() ?? $change, 'clientSecret' => null];
        }

        $card = SavedCard::require($reservation, 'change', 'There is no saved card on this booking. Call us to make this change.');
        $key = 'res:'.$reservation->number.':change:'.$change->id;
        $intent = $this->gateway->chargeSavedCard($q->difference(), $card->customerId, $card->paymentMethodId, $key, [
            'booking' => (string) $reservation->number,
            'purpose' => 'change',
            'environment' => (string) app()->environment(),
        ], offSession: $offSession);

        $payment = Payment::create([
            'reservation_id' => $reservation->id,
            'booking_change_id' => $change->id,
            'customer_id' => $reservation->customer_id,
            'purpose' => 'change',
            'method' => 'card',
            'status' => PaymentStatus::Pending,
            'amount_cents' => $q->difference(),
            'idempotency_key' => $key,
            'stripe_payment_intent_id' => $intent->id,
            'stripe_payment_method_id' => $card->paymentMethodId,
            'card_brand' => $card->brand,
            'card_last4' => $card->last4,
        ]);

        return ['change' => $this->settle($payment, $intent), 'clientSecret' => $intent->status === 'requires_action' ? $intent->clientSecret : null];
    }

    /** After 3-D Secure in the browser, or a webhook: read the charge back from Stripe. */
    public function refresh(BookingChange $change): BookingChange
    {
        $payment = $change->payments()->latest('id')->first();
        if ($payment === null || $payment->stripe_payment_intent_id === null || $change->status !== ChangeStatus::PendingPayment) {
            return $change;
        }

        return $this->settle($payment, $this->gateway->retrievePaymentIntent($payment->stripe_payment_intent_id));
    }

    /** The change takes effect: new times, price, extras and driver. Safe to call twice. */
    public function apply(BookingChange $change): void
    {
        DB::transaction(function () use ($change) {
            $change = BookingChange::query()->lockForUpdate()->findOrFail($change->id);
            if ($change->status === ChangeStatus::Applied) {
                return;
            }
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($change->reservation_id);
            $quote = $change->quote;
            $payload = $change->payload;

            $reservation->fill([
                'days' => (int) $quote['days'],
                'subtotal_cents' => (int) $quote['subtotal_cents'],
                'tax_cents' => (int) $quote['tax_cents'],
                'total_cents' => $change->new_total_cents,
                'quote' => $quote,
            ]);
            if ($change->kind === 'dates') {
                $reservation->pickup_at = Carbon::parse((string) $payload['pickup_at'])->utc();
                $reservation->return_at = Carbon::parse((string) $payload['return_at'])->utc();
            }
            $reservation->save();

            $priced = [];
            foreach (is_array($quote['lines'] ?? null) ? $quote['lines'] : [] as $line) {
                if (is_array($line) && ($line['kind'] ?? null) === 'addon') {
                    $priced[(string) $line['label']] = (int) $line['amount_cents'];
                }
            }
            foreach ((array) ($payload['addons'] ?? []) as $id => $qty) {
                $row = $reservation->addons()->firstOrNew(['addon_id' => (int) $id]);
                $row->quantity = (int) $row->quantity + (int) $qty;
                $row->save();
            }
            // Every extra keeps the amount the new quote gives it, so the booking adds up after the change.
            foreach ($reservation->addons()->with('addon')->get() as $row) {
                $row->update(['amount_cents' => $priced[$row->addon->name] ?? $row->amount_cents]);
            }

            if (($payload['driver_id'] ?? null) !== null) {
                $driver = Driver::query()->find((int) $payload['driver_id']);
                if ($driver !== null) {
                    $driver->update(['customer_id' => $reservation->customer_id, 'status' => DriverStatus::Pending, 'submitted_at' => now()]);
                    app(BookingNotifier::class)->driverSubmitted($driver);
                    $reservation->drivers()->syncWithoutDetaching([$driver->id => ['role' => 'additional']]);
                }
            }

            $change->update(['status' => ChangeStatus::Applied, 'applied_at' => now()]);
            activity()->performedOn($reservation)->log('Changed online: '.($change->kind === 'dates' ? 'new dates' : 'extras or a driver added'));
        });
    }

    private function settle(Payment $payment, PaymentIntentResult $intent): BookingChange
    {
        $change = $payment->bookingChange()->firstOrFail();
        if ($intent->succeeded()) {
            $payment->update(['status' => PaymentStatus::Succeeded, 'paid_at' => $payment->paid_at ?? now(), 'failure_code' => null]);
            $this->apply($change);
            app(BookingNotifier::class)->paid($payment);
        } elseif (! in_array($intent->status, ['requires_action', 'processing', 'requires_confirmation'], true)) {
            $payment->update(['status' => PaymentStatus::Failed, 'failure_code' => $intent->declineCode ?? $intent->status]);
            $change->update(['status' => ChangeStatus::Failed]);
            if ($change->source === 'staff') {   // approved by staff, charged with the renter away: tell the team
                app(BookingNotifier::class)->paymentFailed($change->reservation, $payment->amount_cents, DocumentFacts::card($payment->card_brand, $payment->card_last4),
                    (string) ($intent->declineCode ?? $intent->status), 'The approved change could not be charged to the saved card. Send a pay link or call the renter.', 'pay:'.$payment->id);
            }
        }

        return $change->fresh() ?? $change;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $problems
     */
    private function quote(Reservation $reservation, string $kind, TripRequest $trip, array $payload, array $problems, bool $ignorePickupChecks = false, bool $ignoreTimes = false): ChangeQuote
    {
        if (! $this->canChange($reservation)) {
            $problems[] = 'This booking can no longer be changed online. Call us and we will help.';
        }
        try {
            $this->rules->check($trip);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $skip = ($ignorePickupChecks && in_array($field, ['pickup_at', 'pickup_place', 'return_place'], true))
                    || ($ignoreTimes && in_array($field, ['pickup_at', 'return_at'], true));
                if (! $skip) {
                    array_push($problems, ...$messages);
                }
            }
        }
        if ($problems === [] && ! $this->availability->fits($trip, ignoreReservationId: $reservation->id)) {
            $problems[] = $kind === 'dates'
                ? 'The car is not free for these dates. Try other dates or call us.'
                : 'That extra is not free for your dates. Try fewer, or call us.';
        }
        $quote = $this->prices->for($trip);
        if (! $quote->isComplete()) {
            $problems[] = 'This change cannot be priced online yet. Call us and we will do it for you.';
        }

        return new ChangeQuote($reservation, $kind, $trip, $quote, $payload, array_values(array_unique($problems)));
    }
}
