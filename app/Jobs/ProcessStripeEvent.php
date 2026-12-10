<?php

namespace App\Jobs;

use App\Domain\Deposits\DepositCards;
use App\Domain\Deposits\Deposits;
use App\Domain\Deposits\Refunds;
use App\Domain\Emails\BookingNotifier;
use App\Domain\Manage\BookingChanges;
use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentRecorder;
use App\Models\Deposit;
use App\Models\Payment;
use App\Models\StripeEvent;
use App\Support\LocalTime;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Handles one saved Stripe webhook. Reads the PaymentIntent back from Stripe rather than trusting
 * the event body. Disputes are kept for Phase 12 (flag and gather documents).
 */
class ProcessStripeEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $eventId) {}

    public function handle(PaymentGateway $gateway, PaymentRecorder $recorder, Deposits $deposits, Refunds $refunds, BookingChanges $changes): void
    {
        $event = StripeEvent::find($this->eventId);
        if ($event === null || $event->processed_at !== null) {
            return;
        }
        $id = (string) $event->object_id;
        $deposit = str_starts_with($event->type, 'payment_intent.') ? Deposit::query()->firstWhere('stripe_payment_intent_id', $id) : null;
        $change = str_starts_with($event->type, 'payment_intent.') ? Payment::query()->where('stripe_payment_intent_id', $id)->whereNotNull('booking_change_id')->first()?->bookingChange : null;

        match (true) {
            // A deposit hold: placed, 3-D Secure finished, released or expired at the bank.
            $deposit !== null => $deposits->refresh($deposit),
            // A trip change paid after 3-D Secure: apply it once Stripe says it is paid.
            $change !== null => $changes->refresh($change),
            $event->type === 'payment_intent.succeeded' => $recorder->succeeded($gateway->retrievePaymentIntent($id)),
            $event->type === 'payment_intent.payment_failed' => $recorder->failed($gateway->retrievePaymentIntent($id)),
            in_array($event->type, ['refund.created', 'refund.updated', 'refund.failed'], true) => $refunds->refresh($id),
            $event->type === 'charge.dispute.created' => $this->dispute($event),
            // A card saved for the deposit hold in Manage My Booking (QA BUG-06).
            $event->type === 'setup_intent.succeeded' => app(DepositCards::class)->refreshIntent($id),
            default => null,
        };

        DB::table('stripe_events')->where('id', $event->id)->whereNull('processed_at')->update(['processed_at' => now(), 'error' => null]);
    }

    /** A card holder disputed a charge: tell the bookings team (S05); the answer is given in Stripe. */
    private function dispute(StripeEvent $event): void
    {
        $object = (array) data_get($event->payload, 'data.object', []);
        $payment = Payment::query()->with('reservation')->firstWhere('stripe_payment_intent_id', (string) ($object['payment_intent'] ?? ''));
        if ($payment?->reservation === null) {
            return;
        }
        $due = data_get($object, 'evidence_details.due_by');
        app(BookingNotifier::class)->disputeOpened($payment->reservation, (string) ($object['id'] ?? $event->object_id), (int) ($object['amount'] ?? 0),
            str((string) ($object['reason'] ?? 'unknown'))->replace('_', ' ')->ucfirst()->toString(), is_numeric($due) ? LocalTime::format(Carbon::createFromTimestamp((int) $due), 'M j, Y') : null);
    }

    public function failed(\Throwable $e): void
    {
        StripeEvent::whereKey($this->eventId)->update(['error' => mb_substr($e->getMessage(), 0, 1000)]);
    }
}
