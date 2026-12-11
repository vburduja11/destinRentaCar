<?php

namespace App\Domain\Drivers;

use App\Domain\Reservations\ReservationStatus;
use App\Models\Driver;
use App\Models\Reservation;
use App\Support\LocalTime;
use Illuminate\Support\Collection;

/**
 * fix/input-validation: is a driver's license (and, for the main renter, the insurance) valid for each upcoming trip?
 * Used when staff approve, by the nightly check (documents:check-expiry) and at the pickup gate.
 * "Valid for the trip" means it runs until the return day plus the buffer in rule 22 (DriverChecks::validFrom).
 */
final class DocumentValidity
{
    public function __construct(private readonly DriverChecks $checks) {}

    /** @return Collection<int, Reservation> trips not finished yet, soonest first */
    public function upcoming(Driver $driver): Collection
    {
        return $driver->reservations()
            ->whereIn('reservations.status', [ReservationStatus::PendingPayment, ReservationStatus::Confirmed])
            ->where('return_at', '>', now())->orderBy('pickup_at')->get();
    }

    /**
     * Which documents end too soon for this trip: license and/or insurance (insurance only for the main renter).
     *
     * @return list<string>
     */
    public function endsTooSoon(Driver $driver, Reservation $r): array
    {
        $from = $this->checks->validFrom($r->return_at);
        $out = [];
        if ($driver->license_expires->lt($from)) {
            $out[] = 'license';
        }
        if ($this->isMain($driver, $r) && ($driver->insurance_expires === null || $driver->insurance_expires->lt($from))) {
            $out[] = 'insurance';
        }

        return $out;
    }

    /** The renter of the booking (insurance is theirs); additional drivers only bring a license. */
    private function isMain(Driver $driver, Reservation $r): bool
    {
        return $r->drivers()->wherePivot('role', 'main')->whereKey($driver->id)->exists();
    }

    /** @return list<string> why staff may not approve yet (empty: fine) */
    public function approvalProblems(Driver $driver): array
    {
        $today = LocalTime::fromUtc(now())->startOfDay();
        $trips = $this->upcoming($driver);
        $mainTrips = $trips->filter(fn (Reservation $r) => $this->isMain($driver, $r));
        $problems = [];

        if ($driver->license_expires->lt($today)) {
            $problems[] = 'The license has expired.';
        } elseif ($r = $trips->first(fn (Reservation $r) => $driver->license_expires->lt($this->checks->validFrom($r->return_at)))) {
            $problems[] = "The license ends before the trip does (booking #{$r->number}).";
        }
        if ($mainTrips->isNotEmpty()) {
            if ($driver->insurance_expires === null) {
                $problems[] = 'Enter the insurance end date from the card first.';
            } elseif ($driver->insurance_expires->lt($today)) {
                $problems[] = 'The insurance has expired.';
            } elseif ($r = $mainTrips->first(fn (Reservation $r) => $driver->insurance_expires->lt($this->checks->validFrom($r->return_at)))) {
                $problems[] = "The insurance ends before the trip does (booking #{$r->number}).";
            }
        }

        return $problems;
    }
}
