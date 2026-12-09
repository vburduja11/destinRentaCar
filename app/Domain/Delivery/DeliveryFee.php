<?php

namespace App\Domain\Delivery;

/** One delivery or collection fee. A null amount means the owner has not set it yet (see $missing). */
final class DeliveryFee
{
    public function __construct(
        public readonly ?int $cents,
        public readonly string $label,
        public readonly ?string $missing = null,
    ) {}
}
