<?php

namespace App\Domain\Payments;

use RuntimeException;

/**
 * The payment provider could not do what was asked (not a card decline: those come back as results).
 * The message is written for staff and renters; the provider's own text stays in the log.
 */
final class GatewayError extends RuntimeException
{
    public static function from(\Throwable $e, ?string $code = null): self
    {
        $message = match ($code) {
            'resource_missing' => 'Stripe has no record of this payment. Sample bookings made without Stripe cannot be charged or refunded.',
            'charge_already_refunded' => 'This payment was already refunded in Stripe.',
            'payment_intent_unexpected_state' => 'Stripe says this payment cannot do that any more (it may be captured, released or expired). Refresh and check its status.',
            'amount_too_large' => 'That is more than Stripe allows for this payment.',
            default => 'Stripe could not do that right now. Try again in a minute; if it keeps failing, check the Stripe dashboard.',
        };
        report($e);

        return new self($message, 0, $e);
    }
}
