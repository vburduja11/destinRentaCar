<?php

namespace App\Jobs;

use App\Domain\Payments\PaymentGateway;
use App\Domain\Payments\PaymentRecorder;
use App\Models\StripeEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Handles one saved Stripe webhook. Reads the PaymentIntent back from Stripe rather than trusting
 * the event body. Deposits, refunds and disputes are handled from Phase 10; until then they are kept.
 */
class ProcessStripeEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public int $eventId) {}

    public function handle(PaymentGateway $gateway, PaymentRecorder $recorder): void
    {
        $event = StripeEvent::find($this->eventId);
        if ($event === null || $event->processed_at !== null) {
            return;
        }

        match ($event->type) {
            'payment_intent.succeeded' => $recorder->succeeded($gateway->retrievePaymentIntent((string) $event->object_id)),
            'payment_intent.payment_failed' => $recorder->failed($gateway->retrievePaymentIntent((string) $event->object_id)),
            default => null,
        };

        DB::table('stripe_events')->where('id', $event->id)->whereNull('processed_at')->update(['processed_at' => now(), 'error' => null]);
    }

    public function failed(\Throwable $e): void
    {
        StripeEvent::whereKey($this->eventId)->update(['error' => mb_substr($e->getMessage(), 0, 1000)]);
    }
}
