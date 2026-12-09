<?php

namespace App\Domain\Pricing;

/** One line of the price summary. Kinds follow spec reservation_lines. */
final class QuoteLine
{
    public function __construct(
        public readonly string $kind,
        public readonly string $label,
        public readonly int $quantity,
        public readonly int $unitCents,
        public readonly int $amountCents,
        public readonly bool $taxable = true,
    ) {}

    /** @return array{kind: string, label: string, quantity: int, unit_cents: int, amount_cents: int, taxable: bool} */
    public function toArray(): array
    {
        return ['kind' => $this->kind, 'label' => $this->label, 'quantity' => $this->quantity, 'unit_cents' => $this->unitCents, 'amount_cents' => $this->amountCents, 'taxable' => $this->taxable];
    }
}
