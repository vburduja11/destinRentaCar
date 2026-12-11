<?php

namespace App\Domain\Fleet;

use App\Domain\Reservations\AvailabilityService;
use App\Domain\Reservations\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Figma A06 Calendar: "Drag a booking to another car: we re-check it is free first." A car of the booked
 * class, or (owner, Dec 10) a similar car of another class when none of the booked class is free; the price
 * stays as booked. Only a car in service, only if no other booking has it then, and never one its own
 * class still needs.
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
            $similar = $vehicle->vehicle_class_id !== $reservation->vehicle_class_id;
            if ($similar) {
                $this->guardSimilar($reservation, $vehicle);
            }
            if (in_array($vehicle->status, [VehicleStatus::Maintenance, VehicleStatus::OutOfService, VehicleStatus::Retired], true)) {
                throw ValidationException::withMessages(['move' => $vehicle->label().' is '.strtolower($vehicle->status->label()).'.']);
            }
            $clash = Reservation::query()->holdingInventory()->where('vehicle_id', $vehicle->id)->whereKeyNot($reservation->id)
                ->where('pickup_at', '<', $reservation->return_at)->where('return_at', '>', $reservation->pickup_at)->first();
            if ($clash !== null) {
                throw ValidationException::withMessages(['move' => $vehicle->label().' is booked then (#'.$clash->number.').']);
            }

            $from = $reservation->vehicle_id;
            $reservation->update(['vehicle_id' => $vehicle->id]);
            activity()->performedOn($reservation)->causedBy($by)->withProperties(['from' => $from, 'to' => $vehicle->id])->log($similar
                ? 'Similar car given: '.$vehicle->label().' for a '.$reservation->vehicleClass->displayName().' booking · price unchanged'
                : 'Car assigned: '.$vehicle->label());
        });
    }

    /**
     * Cars of the booked class that could take this booking: in service and not booked by anyone else for its dates.
     *
     * @return Collection<int, Vehicle>
     */
    public function freeCars(Reservation $reservation): Collection
    {
        return Vehicle::query()->where('vehicle_class_id', $reservation->vehicle_class_id)
            ->whereNotIn('status', [VehicleStatus::Maintenance, VehicleStatus::OutOfService, VehicleStatus::Retired])
            ->whereDoesntHave('reservations', fn ($q) => $q->holdingInventory()->whereKeyNot($reservation->id)
                ->where('pickup_at', '<', $reservation->return_at)->where('return_at', '>', $reservation->pickup_at))
            ->orderBy('id')->get();
    }

    /** A car of $other may stand in for $booked: the same kind of vehicle (VehicleCategory::kind). */
    public static function similar(VehicleClass $booked, VehicleClass $other): bool
    {
        return $booked->category->kind() === $other->category->kind();
    }

    /** True when no car of the booking's own class is in service and free for its dates (so a similar car may be given). */
    public function bookedClassFull(Reservation $reservation): bool
    {
        return ! Vehicle::query()->where('vehicle_class_id', $reservation->vehicle_class_id)
            ->whereNotIn('status', [VehicleStatus::Maintenance, VehicleStatus::OutOfService, VehicleStatus::Retired])
            ->whereDoesntHave('reservations', fn ($q) => $q->holdingInventory()->whereKeyNot($reservation->id)
                ->where('pickup_at', '<', $reservation->return_at)->where('return_at', '>', $reservation->pickup_at))
            ->exists();
    }

    private function guardSimilar(Reservation $reservation, Vehicle $vehicle): void
    {
        if (! self::similar($reservation->vehicleClass, $vehicle->vehicleClass)) {
            throw ValidationException::withMessages(['move' => 'A '.$vehicle->vehicleClass->category->singular().' is not similar to a '.$reservation->vehicleClass->category->singular().'.']);
        }
        if (! $this->bookedClassFull($reservation)) {
            throw ValidationException::withMessages(['move' => 'A '.$reservation->vehicleClass->displayName().' is free then: give that one.']);
        }
        if (app(AvailabilityService::class)->availableUnits($vehicle->vehicleClass, $reservation->pickup_at, $reservation->return_at, ignoreReservationId: $reservation->id) === 0) {
            throw ValidationException::withMessages(['move' => $vehicle->label().' is needed for '.$vehicle->vehicleClass->displayName().' bookings then.']);
        }
    }
}
