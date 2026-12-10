<?php

namespace App\Domain\Deposits;

use App\Domain\Documents\DocumentFacts;
use App\Domain\Emails\BookingNotifier;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentIntentResult;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\SavedCard;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Deposit;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The deposit hold from placing to settling (spec §10, Notion I6):
 * a manual-capture PaymentIntent on the card saved at booking. After the return, charges up to the
 * hold are captured and Stripe releases the rest; no charges cancel it; charges above it capture the
 * whole hold and the difference goes on the saved card. Amounts and timing come only from the rules.
 */
final class Deposits
{
    public function __construct(private readonly PaymentGateway $gateway, private readonly DepositPlanner $planner) {}

    /** The deposit that matters now: the open one, else the latest. */
    public function current(Reservation $reservation): ?Deposit
    {
        return $reservation->deposits()->whereIn('status', DepositStatus::open())->latest('attempt')->first()
            ?? $reservation->deposits()->where('status', '!=', DepositStatus::Replaced)->latest('attempt')->first();
    }

    /** At booking: when rule 5 places the hold by itself, put it in the queue for the scheduled job. */
    public function schedule(Reservation $reservation): ?Deposit
    {
        $at = $this->planner->placeAt($reservation);
        $amount = $this->planner->amountFor($reservation);
        if ($at === null || $amount === null || $reservation->deposits()->exists()) {
            return null;
        }

        return $reservation->deposits()->create([
            'attempt' => 1,
            'status' => DepositStatus::Scheduled,
            'amount_cents' => $amount,
            'idempotency_key' => $this->key($reservation, 1),
            'place_at' => $at,
        ]);
    }

    /** "Place deposit" at the counter, or the scheduled job (off session). Placing twice returns the same hold. */
    public function place(Reservation $reservation, ?User $by = null, bool $offSession = false): Deposit
    {
        return DB::transaction(function () use ($reservation, $by, $offSession) {
            Reservation::query()->whereKey($reservation->id)->lockForUpdate()->first();
            $open = $reservation->deposits()->whereIn('status', DepositStatus::open())->latest('attempt')->first();

            return $open ?? $this->hold($reservation, $by, $offSession, $reservation->deposits()->where('status', DepositStatus::Scheduled)->first());
        });
    }

    /** After 3-D Secure on the iPad, or a webhook: read the hold back from Stripe. */
    public function refresh(Deposit $deposit): Deposit
    {
        if ($deposit->stripe_payment_intent_id === null || ! in_array($deposit->status, [DepositStatus::Held, DepositStatus::NeedsAction, DepositStatus::Scheduled], true)) {
            return $deposit;
        }

        return $this->apply($deposit, $this->gateway->retrievePaymentIntent($deposit->stripe_payment_intent_id));
    }

    /** Keep part or all of the hold (Figma A12 "Capture deposit"); Stripe releases the rest. */
    public function capture(Deposit $deposit, int $cents, string $reason, ?User $by = null): Deposit
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Write why part of the deposit is kept.']);
        }
        if ($cents < 1 || $cents > $deposit->amount_cents) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount up to the hold.']);
        }

        return DB::transaction(function () use ($deposit, $cents, $reason, $by) {
            $deposit = Deposit::query()->lockForUpdate()->findOrFail($deposit->id);
            $this->guardHeld($deposit);
            $key = $deposit->idempotency_key.':capture';
            $intent = $this->gateway->capture((string) $deposit->stripe_payment_intent_id, $cents, $key);

            $deposit->update([
                'status' => $cents === $deposit->amount_cents ? DepositStatus::Kept : DepositStatus::PartlyKept,
                'kept_cents' => $cents,
                'settled_by' => $by?->id,
                'settled_at' => now(),
                'settle_reason' => mb_substr($reason, 0, 255),
                'release_at' => null,
            ]);
            Payment::create([
                'reservation_id' => $deposit->reservation_id,
                'customer_id' => $deposit->reservation->customer_id,
                'purpose' => 'deposit_kept',
                'method' => 'card',
                'status' => PaymentStatus::Succeeded,
                'amount_cents' => $cents,
                'idempotency_key' => $key,
                'stripe_payment_intent_id' => $intent->id,
                'stripe_payment_method_id' => $deposit->stripe_payment_method_id,
                'card_brand' => $deposit->card_brand,
                'card_last4' => $deposit->card_last4,
                'card_exp_month' => $deposit->card_exp_month,
                'card_exp_year' => $deposit->card_exp_year,
                'card_funding' => $deposit->card_funding,
                'paid_at' => now(),
            ]);
            activity()->performedOn($deposit->reservation)->causedBy($by)->log('Deposit: kept '.number_format($cents / 100, 2).' · '.$reason);

            return $deposit;
        });
    }

    /** Release the whole hold. */
    public function release(Deposit $deposit, ?User $by = null, string $reason = 'Released in full'): Deposit
    {
        return DB::transaction(function () use ($deposit, $by, $reason) {
            $deposit = Deposit::query()->lockForUpdate()->findOrFail($deposit->id);
            if (! $deposit->status->isOpen()) {
                throw ValidationException::withMessages(['deposit' => 'This deposit is no longer on hold.']);
            }
            $this->gateway->cancel((string) $deposit->stripe_payment_intent_id, $deposit->idempotency_key.':release');
            $deposit->update(['status' => DepositStatus::Released, 'settled_by' => $by?->id, 'settled_at' => now(), 'settle_reason' => $reason, 'release_at' => null, 'client_secret' => null]);
            activity()->performedOn($deposit->reservation)->causedBy($by)->log('Deposit released in full');
            app(BookingNotifier::class)->depositSettled($deposit);

            return $deposit;
        });
    }

    /**
     * After the return: what the booking still owes (the return charges staff added) is taken from the hold;
     * above the hold, the difference goes on the saved card. Nothing owed releases the hold.
     */
    public function settle(Deposit $deposit, ?User $by = null): Deposit
    {
        $reservation = $deposit->reservation;
        $owed = $reservation->balanceCents();
        if ($owed <= 0) {
            return $this->release($deposit, $by, 'Clean return: released in full');
        }

        $labels = $reservation->lines()->where('stage', 'return')->pluck('label')->implode(', ');
        $reason = 'Return charges'.($labels !== '' ? ': '.$labels : '');
        $kept = $this->capture($deposit, min($owed, $deposit->amount_cents), $reason, $by);

        if ($owed > $deposit->amount_cents) {
            $this->chargeDifference($reservation, $kept, $owed - $deposit->amount_cents);
        }
        app(BookingNotifier::class)->depositSettled($kept);

        return $kept;
    }

    /** Rule 7: the return inspection starts the release clock. */
    public function scheduleRelease(Reservation $reservation, \DateTimeInterface $inspectedAt): void
    {
        $deposit = $reservation->deposits()->where('status', DepositStatus::Held)->latest('attempt')->first();
        $deposit?->update(['release_at' => $this->planner->releaseAt($inspectedAt)]);
    }

    /**
     * The scheduled job (every 15 minutes): place due holds, settle holds whose release time came,
     * and renew (rule 6) or flag holds that expire within 24 hours while the car is still out.
     *
     * @return array{placed: int, settled: int, renewed: int, alerted: int}
     */
    public function runDue(): array
    {
        $done = ['placed' => 0, 'settled' => 0, 'renewed' => 0, 'alerted' => 0];

        Deposit::query()->where('status', DepositStatus::Scheduled)->where('place_at', '<=', now())
            ->whereHas('reservation', fn ($q) => $q->where('status', ReservationStatus::Confirmed))
            ->each(function (Deposit $d) use (&$done) {
                try {
                    $this->place($d->reservation, null, offSession: true);
                    $done['placed']++;
                } catch (ValidationException $e) {
                    $d->update(['status' => DepositStatus::Failed, 'failure_code' => 'not_placed: '.mb_substr((string) collect($e->errors())->flatten()->first(), 0, 200)]);
                }
            });

        Deposit::query()->where('status', DepositStatus::Held)->where('release_at', '<=', now())
            ->whereHas('reservation', fn ($q) => $q->whereIn('status', [ReservationStatus::Returned, ReservationStatus::Closed]))
            ->each(function (Deposit $d) use (&$done) {
                $this->settle($d);
                $done['settled']++;
            });

        Deposit::query()->where('status', DepositStatus::Held)->whereNull('release_at')->where('expires_at', '<=', now()->addDay())
            ->whereHas('reservation', fn ($q) => $q->whereIn('status', [ReservationStatus::Confirmed, ReservationStatus::CheckedOut]))
            ->each(function (Deposit $d) use (&$done) {
                if ($this->planner->renewsLongTrips() && $this->renew($d)) {
                    $done['renewed']++;
                } elseif ($d->expiry_alerted_at === null) {
                    $d->update(['expiry_alerted_at' => now()]);
                    app(BookingNotifier::class)->depositExpiring($d);
                    $done['alerted']++;
                }
            });

        return $done;
    }

    /** Rule 6 "Place a new hold before the old one expires": new hold first, then let the old one go. */
    private function renew(Deposit $old): bool
    {
        return DB::transaction(function () use ($old) {
            $new = $this->hold($old->reservation, null, true, null);
            if ($new->status !== DepositStatus::Held) {
                return false;
            }
            $this->gateway->cancel((string) $old->stripe_payment_intent_id, $old->idempotency_key.':release');
            $old->update(['status' => DepositStatus::Replaced, 'replaced_by_id' => $new->id, 'settled_at' => now(), 'settle_reason' => 'Renewed before it expired']);

            return true;
        });
    }

    private function hold(Reservation $reservation, ?User $by, bool $offSession, ?Deposit $row): Deposit
    {
        $amount = $this->planner->amountFor($reservation);
        if ($amount === null) {
            throw ValidationException::withMessages(['deposit' => 'Set the deposit hold in rule 4 first.']);
        }
        [$customerId, $methodId] = $this->savedCard($reservation);

        $attempt = $row !== null ? $row->attempt : (int) $reservation->deposits()->max('attempt') + 1;
        $row ??= $reservation->deposits()->create([
            'attempt' => $attempt,
            'status' => DepositStatus::Scheduled,
            'amount_cents' => $amount,
            'idempotency_key' => $this->key($reservation, $attempt),
        ]);
        $row->update(['amount_cents' => $amount, 'placed_by' => $by?->id, 'placed_at' => now()]);

        $intent = $this->gateway->placeHold($amount, $customerId, $methodId, $row->idempotency_key, [
            'booking' => (string) $reservation->number,
            'purpose' => 'deposit',
            'environment' => (string) app()->environment(),
        ], $offSession);

        $deposit = $this->apply($row, $intent);
        activity()->performedOn($reservation)->causedBy($by)->log('Deposit hold: '.$deposit->status->label());

        return $deposit;
    }

    private function apply(Deposit $deposit, PaymentIntentResult $intent): Deposit
    {
        $card = $intent->card;
        $deposit->fill([
            'stripe_payment_intent_id' => $intent->id,
            'stripe_payment_method_id' => $intent->paymentMethodId ?? $deposit->stripe_payment_method_id,
        ]);
        if ($card !== null) {
            $deposit->fill(['card_brand' => $card->brand, 'card_last4' => $card->last4, 'card_exp_month' => $card->expMonth, 'card_exp_year' => $card->expYear, 'card_funding' => $card->funding]);
        }

        match ($intent->status) {
            'requires_capture' => $deposit->fill([
                'status' => DepositStatus::Held, 'client_secret' => null, 'failure_code' => null,
                'expires_at' => $intent->captureBefore !== null ? CarbonImmutable::instance($intent->captureBefore) : null,
            ]),
            'requires_action', 'requires_confirmation' => $deposit->fill(['status' => DepositStatus::NeedsAction, 'client_secret' => $intent->clientSecret]),
            'canceled' => $deposit->fill(['status' => $deposit->status === DepositStatus::Released ? DepositStatus::Released : DepositStatus::Expired, 'client_secret' => null]),
            'succeeded', 'processing' => null,
            default => $deposit->fill(['status' => DepositStatus::Failed, 'client_secret' => null, 'failure_code' => $intent->declineCode ?? $intent->status]),
        };
        $deposit->save();
        if ($deposit->status === DepositStatus::Held && $deposit->wasChanged('status')) {
            app(BookingNotifier::class)->depositHeld($deposit);
        }

        return $deposit;
    }

    private function chargeDifference(Reservation $reservation, Deposit $deposit, int $cents): Payment
    {
        [$customerId, $methodId] = $this->savedCard($reservation);
        $key = 'res:'.$reservation->number.':return:'.($reservation->payments()->where('purpose', 'extra_charge')->count() + 1);
        $intent = $this->gateway->chargeSavedCard($cents, $customerId, $methodId, $key, [
            'booking' => (string) $reservation->number,
            'purpose' => 'extra_charge',
            'environment' => (string) app()->environment(),
        ]);
        $paid = $intent->succeeded();

        $payment = Payment::create([
            'reservation_id' => $reservation->id,
            'customer_id' => $reservation->customer_id,
            'purpose' => 'extra_charge',
            'method' => 'card',
            'status' => $paid ? PaymentStatus::Succeeded : ($intent->status === 'processing' ? PaymentStatus::Pending : PaymentStatus::Failed),
            'amount_cents' => $cents,
            'idempotency_key' => $key,
            'stripe_payment_intent_id' => $intent->id,
            'stripe_payment_method_id' => $methodId,
            'card_brand' => $intent->card !== null ? $intent->card->brand : $deposit->card_brand,
            'card_last4' => $intent->card !== null ? $intent->card->last4 : $deposit->card_last4,
            'failure_code' => $paid ? null : ($intent->declineCode ?? $intent->status),
            'paid_at' => $paid ? now() : null,
        ]);
        activity()->performedOn($reservation)->log($paid
            ? 'Return charges above the deposit charged to the saved card'
            : 'Return charges above the deposit: the saved card was declined. Send a pay link.');
        if (! $paid && $payment->status === PaymentStatus::Failed) {
            app(BookingNotifier::class)->paymentFailed($reservation, $cents, DocumentFacts::card($payment->card_brand, $payment->card_last4),
                (string) ($payment->failure_code ?? 'declined'), 'The after-return charge above the deposit was declined. Send the renter a pay link.', 'pay:'.$payment->id);
        }

        return $payment;
    }

    /** @return array{0: string, 1: string} the Stripe customer and the card saved at booking */
    private function savedCard(Reservation $reservation): array
    {
        // A card saved just for the deposit (QA BUG-06) comes first.
        $customerId = $reservation->customer?->stripe_customer_id;
        if ($reservation->deposit_payment_method_id !== null && $customerId !== null) {
            return [$customerId, $reservation->deposit_payment_method_id];
        }
        $card = SavedCard::require($reservation);

        return [$card->customerId, $card->paymentMethodId];
    }

    private function guardHeld(Deposit $deposit): void
    {
        if ($deposit->status !== DepositStatus::Held || $deposit->stripe_payment_intent_id === null) {
            throw ValidationException::withMessages(['deposit' => 'Only a deposit on hold can be kept.']);
        }
    }

    private function key(Reservation $reservation, int $attempt): string
    {
        return 'res:'.$reservation->number.':deposit:'.$attempt.':'.$reservation->id;
    }
}
