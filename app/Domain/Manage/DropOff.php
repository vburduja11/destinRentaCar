<?php

namespace App\Domain\Manage;

use App\Domain\Reservations\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Validation\ValidationException;

/**
 * Airport self-service return (spec §15): the renter parks where the drop-off email says, leaves the
 * keys and taps "Car dropped off". Staff then collect the car and do the return inspection.
 */
final class DropOff
{
    public const AIRPORTS = ['vps', 'ecp', 'dts'];

    public function isAirportReturn(Reservation $reservation): bool
    {
        return in_array($reservation->returnLocation?->code, self::AIRPORTS, true);
    }

    /** From 24 hours before the return, while the car is out and not yet marked. */
    public function canMark(Reservation $reservation): bool
    {
        return $this->isAirportReturn($reservation)
            && $reservation->status === ReservationStatus::CheckedOut
            && $reservation->dropped_off_at === null
            && now()->greaterThanOrEqualTo($reservation->return_at->copy()->subDay());
    }

    public function mark(Reservation $reservation): void
    {
        if (! $this->canMark($reservation)) {
            throw ValidationException::withMessages(['dropoff' => 'You can tap this on return day, once the car is parked.']);
        }
        $reservation->update(['dropped_off_at' => now()]);
        activity()->performedOn($reservation)->log('Renter tapped "Car dropped off"');
    }
}
