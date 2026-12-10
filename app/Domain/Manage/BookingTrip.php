<?php

namespace App\Domain\Manage;

use App\Domain\Delivery\Place;
use App\Domain\Reservations\TripRequest;
use App\Models\Reservation;
use Carbon\CarbonImmutable;

/** A booking as a trip again, so the one price calculator can price a change to it. */
final class BookingTrip
{
    /**
     * @param  array<int, int>|null  $addons  addon id => quantity (the whole new set)
     */
    public static function from(Reservation $reservation, ?CarbonImmutable $pickupAt = null, ?CarbonImmutable $returnAt = null, ?array $addons = null, ?int $additionalDrivers = null): TripRequest
    {
        $saved = $reservation->hold->trip ?? [];

        return new TripRequest(
            $reservation->vehicleClass,
            $pickupAt ?? CarbonImmutable::instance($reservation->pickup_at),
            $returnAt ?? CarbonImmutable::instance($reservation->return_at),
            self::place($reservation, 'pickup'),
            self::place($reservation, 'return'),
            array_filter($addons ?? self::addons($reservation), fn (int $qty) => $qty > 0),
            $additionalDrivers ?? self::additionalDrivers($reservation),
            (bool) ($saved['under_25'] ?? false),
        );
    }

    /** @return array<int, int> */
    public static function addons(Reservation $reservation): array
    {
        $addons = [];
        foreach ($reservation->addons()->get() as $row) {
            $addons[$row->addon_id] = ($addons[$row->addon_id] ?? 0) + (int) $row->quantity;
        }

        return $addons;
    }

    public static function additionalDrivers(Reservation $reservation): int
    {
        $listed = $reservation->drivers()->wherePivot('role', 'additional')->count();

        return max($listed, (int) ($reservation->hold?->trip['additional_drivers'] ?? 0));
    }

    private static function place(Reservation $reservation, string $end): Place
    {
        $location = $end === 'pickup' ? $reservation->pickupLocation : $reservation->returnLocation;

        return $location !== null
            ? Place::location($location)
            : Place::address((string) ($end === 'pickup' ? $reservation->pickup_zip : $reservation->return_zip), $end === 'pickup' ? $reservation->pickup_address : $reservation->return_address);
    }
}
