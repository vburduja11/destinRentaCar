<?php

namespace App\Domain\Payments;

/** What we keep from a Stripe Refund. */
final readonly class RefundResult
{
    public function __construct(
        public string $id,
        public int $amountCents,
        public string $status,            // pending, requires_action, succeeded, failed, canceled
        public ?string $failureReason = null,
    ) {}
}
