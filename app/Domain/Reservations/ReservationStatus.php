<?php

namespace App\Domain\Reservations;

/** Spec §data: reservations.status. */
enum ReservationStatus: string
{
    case PendingPayment = 'pending_payment';
    case Confirmed = 'confirmed';
    case CheckedOut = 'checked_out';
    case Returned = 'returned';
    case Closed = 'closed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    /** Statuses that keep a car (and its extras) away from other customers. */
    public function holdsInventory(): bool
    {
        return in_array($this, self::inventoryHolding(), true);
    }

    /** @return list<self> */
    public static function inventoryHolding(): array
    {
        return [self::PendingPayment, self::Confirmed, self::CheckedOut];
    }

    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => 'Awaiting payment',
            self::Confirmed => 'Booked',
            self::CheckedOut => 'Out',
            self::Returned => 'Returned',
            self::Closed => 'Closed',
            self::Cancelled => 'Cancelled',
            self::NoShow => 'No-show',
        };
    }
}
