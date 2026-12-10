<?php

namespace App\Domain\Deposits;

use App\Domain\Agreements\AgreementSigning;
use App\Domain\Settings\Policy;
use App\Models\Reservation;
use Carbon\CarbonImmutable;

/**
 * How much the deposit is and when it is placed, read only from the rules:
 * rule 4 (amount, a class can override), rule 5 (timing, airports apart), rule 6 (long trips), rule 7 (release).
 */
final class DepositPlanner
{
    public function __construct(private readonly Policy $policy, private readonly AgreementSigning $signing) {}

    /** The hold for this booking in cents, or null while rule 4 is not set. */
    public function amountFor(Reservation $reservation): ?int
    {
        $class = $reservation->vehicleClass?->deposit_cents;
        $rule = $this->policy->get('money.deposit_default_cents');

        return $class ?? (is_int($rule) && $rule > 0 ? $rule : null);
    }

    /**
     * When the hold is placed by itself. Null means a person places it (at pickup on the iPad).
     * Airports follow their own rule 5 choice, since nobody is at a counter there.
     */
    public function placeAt(Reservation $reservation): ?CarbonImmutable
    {
        $airport = $this->signing->isAirport($reservation);
        $timing = $airport ? ($this->policy->get('money.airport_deposit_timing') ?? $this->policy->get('money.deposit_timing')) : $this->policy->get('money.deposit_timing');
        $hours = $airport ? ($this->policy->get('money.airport_deposit_hours_before') ?? $this->policy->get('money.deposit_hours_before')) : $this->policy->get('money.deposit_hours_before');

        return match ($timing) {
            'at_booking' => CarbonImmutable::now(),
            'before_pickup' => is_int($hours) && $hours > 0 ? CarbonImmutable::instance($reservation->pickup_at)->subHours($hours) : null,
            default => null,
        };
    }

    /** Rule 5 "At pickup" (or no hour set): staff place the hold before the car leaves. */
    public function placedAtPickup(Reservation $reservation): bool
    {
        return $this->placeAt($reservation) === null;
    }

    /** Rule 6: renew the hold before it expires? Only when the owner chose "Place a new hold". */
    public function renewsLongTrips(): bool
    {
        return $this->policy->get('money.long_rental_deposit') === 'reauthorize';
    }

    /** Rule 7: when the hold is settled after a finished return inspection; null = staff release it by hand. */
    public function releaseAt(\DateTimeInterface $inspectedAt): ?CarbonImmutable
    {
        $hours = $this->policy->get('money.deposit_release_hours');

        return is_int($hours) && $hours >= 0 ? CarbonImmutable::instance($inspectedAt)->addHours($hours) : null;
    }
}
