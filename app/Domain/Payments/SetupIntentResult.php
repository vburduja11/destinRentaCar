<?php

namespace App\Domain\Payments;

/** What we keep from Stripe about a SetupIntent (a card saved for later, no money moved). Never card numbers. */
final readonly class SetupIntentResult
{
    public function __construct(
        public string $id,
        public string $status,
        public ?string $clientSecret = null,
        public ?string $paymentMethodId = null,
        public ?CardDetails $card = null,
        public ?string $customerId = null,
    ) {}

    public function succeeded(): bool
    {
        return $this->status === 'succeeded';
    }
}
