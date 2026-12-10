<?php

namespace App\Domain\Reservations;

use App\Domain\Payments\BookingNumbers;
use App\Domain\Payments\Customers;
use App\Domain\Payments\Renter;
use App\Models\Reservation;
use App\Models\ReservationHold;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Figma A04 "New booking — price check & pay": staff book a phone or walk-in renter at today's prices.
 * The car is kept and the booking stays "Awaiting payment" until it is paid in full, on the counter
 * iPad or by the pay link (no pay at the counter later, no partial payments).
 */
final class PhoneBookings
{
    public const SOURCES = ['phone', 'walk_in'];

    public function __construct(
        private readonly HoldManager $holds,
        private readonly BookingNumbers $numbers,
        private readonly Customers $customers,
        private readonly BookingFromHold $fromHold,
    ) {}

    /** @throws ValidationException the trip does not fit, or a fee is not set yet */
    public function book(TripRequest $trip, Renter $renter, User $by, string $source = 'phone'): Reservation
    {
        $source = in_array($source, self::SOURCES, true) ? $source : 'phone';
        $hold = $this->holds->place($trip, 'staff-'.$by->id);

        return DB::transaction(function () use ($hold, $renter, $by, $source) {
            $hold = ReservationHold::query()->lockForUpdate()->findOrFail($hold->id);
            $customer = $this->customers->forRenter($renter, $by);
            $hold->update(['booking_number' => $this->numbers->next(), 'customer_id' => $customer->id]);

            $reservation = $this->fromHold->create($hold, ReservationStatus::PendingPayment, $source);
            activity()->performedOn($reservation)->causedBy($by)->log(($source === 'phone' ? 'Phone' : 'Walk-in').' booking made by staff: awaiting payment');

            return $reservation;
        });
    }
}
