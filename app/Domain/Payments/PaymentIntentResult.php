<?php

namespace App\Domain\Payments;

/** What we keep from Stripe about a PaymentIntent. Never card numbers. */
final readonly class PaymentIntentResult
{
    public function __construct(
        public string $id,
        public int $amountCents,
        public string $status,
        public ?string $clientSecret = null,
        public ?string $declineCode = null,
        public ?CardDetails $card = null,
        public ?string $paymentMethodId = null,
        public ?\DateTimeImmutable $captureBefore = null,   // holds: Stripe's deadline to capture, never assumed
        public int $amountReceivedCents = 0,
    ) {}

    /** A manual-capture hold that is placed and waiting. */
    public function isHeld(): bool
    {
        return $this->status === 'requires_capture';
    }

    public function succeeded(): bool
    {
        return $this->status === 'succeeded';
    }
}
