<?php

namespace App\Domain\Manage;

/** Figma 06 "Your refund": what was paid, the fee rule 10 keeps, and what goes back. */
final readonly class CancelQuote
{
    public function __construct(
        public int $paidCents,
        public int $feeCents,
        public int $refundCents,
        public ?string $blocked = null,     // why it cannot be cancelled online, in plain words
        public bool $free = false,          // inside the free cancellation window
        public bool $manualRefund = false,  // staff: rule 10 not set, so no refund goes automatically
    ) {}
}
