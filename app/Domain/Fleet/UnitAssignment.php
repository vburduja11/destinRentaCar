<?php

namespace App\Domain\Fleet;

use App\Domain\Reservations\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Figma A06 Calendar: "Drag a booking to another car: we re-check it is free first." Only a car of the
 * booked class (the price is per class), only one in service, and only if no other booking has it then.
 */
final class UnitAssignment
{
    public function assign(Reservation $reservation, Vehicle $vehicle, User $by): void
    {
        DB::transaction(function () use ($reservation, $vehicle, $by) {
            $vehicle = Vehicle::query()->lockForUpdate()->findOrFail($vehicle->id);
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if (! in_array($reservation->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed], true)) {
                throw ValidationException::withMessages(['move' => 'Only a booking that has not started can move to another car.']);
            }
            if ($vehicle->vehicle_class_id !== $reservation->vehicle_class_id) {
                throw ValidationException::withMessages(['move' => 'Pick a '.$reservation->vehicleClass->displayName().': the booking is priced for that class.']);
            }
            if (in_array($vehicle->status, [VehicleStatus::Maintenance, VehicleStatus::OutOfService, VehicleStatus::Retired], true)) {
                throw ValidationException::withMessages(['move' => 'Unit '.$vehicle->unit_number.' is '.strtolower($vehicle->status->label()).'.']);
            }
            $clash = Reservation::query()->holdingInventory()->where('vehicle_id', $vehicle->id)->whereKeyNot($reservation->id)
                ->where('pickup_at', '<', $reservation->return_at)->where('return_at', '>', $reservation->pickup_at)->first();
            if ($clash !== null) {
                throw ValidationException::withMessages(['move' => 'Unit '.$vehicle->unit_number.' is booked then (#'.$clash->number.').']);
            }

            $from = $reservation->vehicle_id;
            $reservation->update(['vehicle_id' => $vehicle->id]);
            activity()->performedOn($reservation)->causedBy($by)->withProperties(['from' => $from, 'to' => $vehicle->id])->log('Car assigned: Unit '.$vehicle->unit_number);
        });
    }
}
