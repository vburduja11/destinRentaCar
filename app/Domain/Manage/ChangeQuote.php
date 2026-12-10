<?php

namespace App\Domain\Manage;

use App\Domain\Pricing\Quote;
use App\Domain\Reservations\TripRequest;
use App\Models\Reservation;

/** What a change would cost before it is saved (Figma 03 "Price change", 05 "To pay now"). */
final readonly class ChangeQuote
{
    /**
     * @param  array<string, mixed>  $payload  what to apply once paid
     * @param  list<string>  $problems  why it cannot be saved, in plain words
     */
    public function __construct(
        public Reservation $reservation,
        public string $kind,
        public TripRequest $trip,
        public Quote $quote,
        public array $payload,
        public array $problems,
    ) {}

    public function oldTotal(): int
    {
        return $this->reservation->total_cents;
    }

    public function newTotal(): int
    {
        return $this->quote->totalCents;
    }

    /** + to pay now, − to get back. */
    public function difference(): int
    {
        return $this->newTotal() - $this->oldTotal();
    }

    public function ok(): bool
    {
        return $this->problems === [];
    }
}
