<?php

namespace App\Domain\Inspections;

/** A proposed return charge. A null amount means the rule behind it is not set yet ($missing says which). */
final readonly class ChargeLine
{
    public function __construct(
        public string $key,
        public string $kind,
        public string $label,
        public ?int $amountCents,
        public ?string $missing = null,
        public int $quantity = 1,
    ) {}

    public function priced(): bool
    {
        return $this->amountCents !== null && $this->amountCents > 0;
    }
}
