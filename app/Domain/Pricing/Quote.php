<?php

namespace App\Domain\Pricing;

/** A priced trip. Incomplete while any price is still missing: such a trip cannot be sold. */
final class Quote
{
    /**
     * @param  list<QuoteLine>  $lines
     * @param  list<string>  $missing  what the owner still has to price
     */
    public function __construct(
        public readonly int $days,
        public readonly array $lines,
        public readonly array $missing,
        public readonly int $subtotalCents,
        public readonly int $taxCents,
        public readonly int $totalCents,
    ) {}

    public function isComplete(): bool
    {
        return $this->missing === [];
    }

    /** @return array{days: int, lines: list<array<string, mixed>>, missing: list<string>, subtotal_cents: int, tax_cents: int, total_cents: int} */
    public function toArray(): array
    {
        return [
            'days' => $this->days,
            'lines' => array_map(fn (QuoteLine $l) => $l->toArray(), $this->lines),
            'missing' => $this->missing,
            'subtotal_cents' => $this->subtotalCents,
            'tax_cents' => $this->taxCents,
            'total_cents' => $this->totalCents,
        ];
    }
}
