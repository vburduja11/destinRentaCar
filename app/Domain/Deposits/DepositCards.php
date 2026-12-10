<?php

namespace App\Domain\Deposits;

use App\Domain\Emails\EmailKind;
use App\Domain\Emails\Emails;
use App\Domain\Manage\ManageAccess;
use App\Domain\Payments\Customers;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\SetupIntentResult;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * QA BUG-06: the deposit hold on another card than the one the trip was paid with. The renter saves it in
 * Manage My Booking with a Stripe SetupIntent (no money moves); the next hold uses it. Only the Stripe IDs,
 * brand, last 4, expiry and funding are kept.
 */
final class DepositCards
{
    public const LINK_HOURS = 72;

    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly Customers $customers,
        private readonly ManageAccess $access,
        private readonly Emails $emails,
    ) {}

    /** The SetupIntent for the Payment Element: the open one again on reload, or a new one. */
    public function start(Reservation $reservation): SetupIntentResult
    {
        $this->guardOpen($reservation);
        if ($reservation->deposit_setup_intent_id !== null) {
            $open = $this->gateway->retrieveSetupIntent($reservation->deposit_setup_intent_id);
            if (! in_array($open->status, ['succeeded', 'canceled'], true)) {
                return $open;
            }
        }
        $customer = $reservation->customer ?? throw ValidationException::withMessages(['card' => 'This booking has no customer.']);
        $customer = $this->customers->withStripe($customer);
        $attempt = (int) $reservation->deposit_card_attempts + 1;

        $intent = $this->gateway->createSetupIntent((string) $customer->stripe_customer_id, 'res:'.$reservation->number.':deposit-card:'.$attempt.':'.$reservation->id, [
            'booking' => (string) $reservation->number,
            'purpose' => 'deposit_card',
            'environment' => (string) app()->environment(),
        ]);
        $reservation->forceFill(['deposit_setup_intent_id' => $intent->id, 'deposit_card_attempts' => $attempt])->save();

        return $intent;
    }

    /** After the Payment Element, or the setup_intent.succeeded webhook: read the SetupIntent back from Stripe. */
    public function refresh(Reservation $reservation): bool
    {
        if ($reservation->deposit_setup_intent_id === null) {
            return false;
        }
        $intent = $this->gateway->retrieveSetupIntent($reservation->deposit_setup_intent_id);
        if (! $intent->succeeded() || $intent->paymentMethodId === null) {
            return false;
        }
        $card = $intent->card;
        $reservation->forceFill([
            'deposit_setup_intent_id' => null,
            'deposit_payment_method_id' => $intent->paymentMethodId,
            'deposit_card_brand' => $card?->brand,
            'deposit_card_last4' => $card?->last4,
            'deposit_card_exp_month' => $card?->expMonth,
            'deposit_card_exp_year' => $card?->expYear,
            'deposit_card_funding' => $card?->funding,
        ])->save();
        activity()->performedOn($reservation)->log('Deposit card saved · '.$this->label($reservation));

        return true;
    }

    /** The setup_intent.succeeded webhook: find the booking by its open SetupIntent. */
    public function refreshIntent(string $setupIntentId): void
    {
        $reservation = Reservation::query()->firstWhere('deposit_setup_intent_id', $setupIntentId);
        if ($reservation !== null) {
            $this->refresh($reservation);
        }
    }

    /** "Send deposit card link" in the workspace: a signed link straight to the deposit card page. */
    public function sendLink(Reservation $reservation, ?User $by = null): string
    {
        $this->guardOpen($reservation);
        $email = (string) $reservation->customer?->email;
        if ($email === '') {
            throw ValidationException::withMessages(['card' => 'This booking has no email address.']);
        }
        $url = $this->access->link($reservation, self::LINK_HOURS * 60, 'deposit-card');
        $this->emails->send(EmailKind::DepositCardLink, $reservation, ['url' => $url], $by);
        activity()->performedOn($reservation)->causedBy($by)->withProperties(['email' => $email])->log('Deposit card link sent');

        return $url;
    }

    /** "Mastercard ending 4444", or null when no separate deposit card is saved. */
    public function label(Reservation $reservation): ?string
    {
        if ($reservation->deposit_payment_method_id === null) {
            return null;
        }

        return $reservation->deposit_card_brand !== null && $reservation->deposit_card_last4 !== null
            ? ucfirst($reservation->deposit_card_brand).' ending '.$reservation->deposit_card_last4
            : 'the deposit card';
    }

    private function guardOpen(Reservation $reservation): void
    {
        if ($reservation->deposits()->whereIn('status', [...DepositStatus::open(), DepositStatus::Kept, DepositStatus::PartlyKept, DepositStatus::Released])->exists()) {
            throw ValidationException::withMessages(['card' => 'The deposit hold is already on a card.']);
        }
        if (in_array($reservation->status, [ReservationStatus::Returned, ReservationStatus::Closed, ReservationStatus::Cancelled, ReservationStatus::NoShow], true)) {
            throw ValidationException::withMessages(['card' => 'This booking is closed.']);
        }
    }
}
