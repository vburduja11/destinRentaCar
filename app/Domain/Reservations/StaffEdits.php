<?php

namespace App\Domain\Reservations;

use App\Domain\Documents\DocumentFacts;
use App\Domain\Emails\BookingNotifier;
use App\Domain\Emails\EmailKind;
use App\Domain\Emails\Emails;
use App\Domain\Manage\BookingChanges;
use App\Domain\Manage\Cancellation;
use App\Domain\Manage\ChangeStatus;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\SavedCard;
use App\Domain\Settings\Policy;
use App\Models\BookingChange;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * QA BUG-08: the workspace "Edit" group (Figma A05). Changes go through the same re-check and re-price as
 * Manage My Booking and are charged or refunded in full when saved (the renter is not here: off session).
 */
final class StaffEdits
{
    public function __construct(
        private readonly BookingChanges $changes,
        private readonly Cancellation $cancellation,
        private readonly PaymentGateway $gateway,
        private readonly Policy $policy,
        private readonly Emails $emails,
    ) {}

    public function changeDates(Reservation $reservation, \DateTimeInterface $pickupAt, \DateTimeInterface $returnAt, User $by): BookingChange
    {
        $q = $this->changes->quoteDates($reservation, CarbonImmutable::instance($pickupAt), CarbonImmutable::instance($returnAt));
        if (! $q->ok()) {
            throw ValidationException::withMessages(['dates' => $q->problems[0]]);
        }
        // Saved as a request and approved at once, so it follows the staff path (off-session charge, logged).
        $change = $reservation->changes()->create([
            'kind' => 'dates', 'status' => ChangeStatus::Requested, 'source' => 'staff', 'payload' => $q->payload,
            'quote' => $q->quote->toArray(), 'old_total_cents' => $q->oldTotal(), 'new_total_cents' => $q->newTotal(), 'difference_cents' => $q->difference(),
        ]);
        $change = $this->changes->approve($change, $by);
        $diff = (int) $change->difference_cents;
        activity()->performedOn($reservation)->causedBy($by)->log('Dates changed by staff'.($diff === 0 ? '' : ($diff > 0 ? ' · charged ' : ' · refunded ').Money::format(abs($diff))));

        return $change;
    }

    /** A later return, same pickup. */
    public function extend(Reservation $reservation, \DateTimeInterface $returnAt, User $by): BookingChange
    {
        if (CarbonImmutable::instance($returnAt)->lessThanOrEqualTo($reservation->return_at)) {
            throw ValidationException::withMessages(['dates' => 'Pick a return after the current one.']);
        }

        return $this->changeDates($reservation, $reservation->pickup_at, $returnAt, $by);
    }

    /** A charge line, taken in full on the saved card at once. A decline leaves it owed (send a pay link). */
    public function addCharge(Reservation $reservation, string $label, int $cents, User $by): Payment
    {
        $label = trim($label);
        if ($label === '') {
            throw ValidationException::withMessages(['chargeLabel' => 'Say what the charge is for.']);
        }
        if ($cents <= 0) {
            throw ValidationException::withMessages(['chargeAmount' => 'Enter an amount above $0.']);
        }
        $card = SavedCard::require($reservation, 'chargeAmount', 'There is no saved card on this booking. Add the charge and send a pay link instead.');

        $line = $reservation->lines()->create(['kind' => 'other', 'stage' => 'adjustment', 'label' => mb_substr($label, 0, 200), 'quantity' => 1, 'amount_cents' => $cents, 'created_by' => $by->id]);
        activity()->performedOn($reservation)->causedBy($by)->log('Charge added · '.$line->label.' · '.Money::format($cents));

        $key = 'res:'.$reservation->number.':charge:'.$line->id;
        $intent = $this->gateway->chargeSavedCard($cents, $card->customerId, $card->paymentMethodId, $key, [
            'booking' => (string) $reservation->number, 'purpose' => 'extra_charge', 'environment' => (string) app()->environment(),
        ]);
        $paid = $intent->succeeded();
        $payment = $reservation->payments()->create([
            'customer_id' => $reservation->customer_id, 'purpose' => 'extra_charge', 'method' => 'card',
            'status' => $paid ? PaymentStatus::Succeeded : ($intent->status === 'processing' ? PaymentStatus::Pending : PaymentStatus::Failed),
            'amount_cents' => $cents, 'idempotency_key' => $key, 'stripe_payment_intent_id' => $intent->id, 'stripe_payment_method_id' => $card->paymentMethodId,
            'card_brand' => $intent->card->brand ?? $card->brand, 'card_last4' => $intent->card->last4 ?? $card->last4,
            'failure_code' => $paid ? null : ($intent->declineCode ?? $intent->status), 'paid_at' => $paid ? now() : null,
        ]);
        if ($paid) {
            app(BookingNotifier::class)->paid($payment);
        } elseif ($payment->status === PaymentStatus::Failed) {
            activity()->performedOn($reservation)->causedBy($by)->log('Charge declined · '.$line->label.'. Send a pay link.');
            app(BookingNotifier::class)->paymentFailed($reservation, $cents, DocumentFacts::card($payment->card_brand, $payment->card_last4),
                (string) $payment->failure_code, 'A charge added in the workspace was declined. Send the renter a pay link.', 'pay:'.$payment->id);
        }

        return $payment;
    }

    public function resendConfirmation(Reservation $reservation, User $by): void
    {
        $email = (string) $reservation->customer?->email;
        if ($email === '') {
            throw ValidationException::withMessages(['email' => 'This booking has no email address.']);
        }
        $this->emails->send(EmailKind::BookingConfirmed, $reservation, [], $by);
        activity()->performedOn($reservation)->causedBy($by)->withProperties(['email' => $email])->log('Confirmation resent');
    }

    /** Rule 10's no-show refund; the deposit hold is released. Returns the refund in cents. */
    public function markNoShow(Reservation $reservation, User $by): int
    {
        if ($reservation->status !== ReservationStatus::Confirmed) {
            throw ValidationException::withMessages(['noShow' => 'Only a confirmed booking that was not picked up can be a no-show.']);
        }
        if ($reservation->pickup_at->isFuture()) {
            throw ValidationException::withMessages(['noShow' => 'Only after the pickup time can a booking be marked no-show.']);
        }
        $bps = $this->policy->get('booking.no_show_refund_bps');
        if (! is_int($bps)) {
            throw ValidationException::withMessages(['noShow' => 'Set the no-show refund in rule 10 first.']);
        }
        $refund = (int) round($this->cancellation->paid($reservation) * $bps / 10000, 0, PHP_ROUND_HALF_UP);
        $percent = rtrim(rtrim(number_format($bps / 100, 2), '0'), '.');

        DB::transaction(fn () => $this->cancellation->close($reservation, $refund, 'No-show', $by,
            "Marked no-show (rule 10: {$percent}% refunded)", 'No-show', ReservationStatus::NoShow));

        return $refund;
    }
}
