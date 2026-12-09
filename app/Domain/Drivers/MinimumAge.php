<?php

namespace App\Domain\Drivers;

use App\Domain\Settings\Policy;
use App\Support\LocalTime;
use Carbon\CarbonInterface;

/** Rule 1: the main driver's age on the pickup day (Central Time). */
final class MinimumAge
{
    public function __construct(private readonly Policy $policy) {}

    /** Returns the message to show, or null when the driver is old enough. */
    public function check(CarbonInterface $dateOfBirth, CarbonInterface $pickupAt): ?string
    {
        $minimum = (int) $this->policy->get('drivers.min_age', 21);

        return self::ageOn($dateOfBirth, $pickupAt) >= $minimum
            ? null
            : "Main driver must be {$minimum} or older";
    }

    public static function ageOn(CarbonInterface $dateOfBirth, CarbonInterface $moment): int
    {
        $day = LocalTime::fromUtc($moment);
        $age = $day->year - $dateOfBirth->year;

        $birthdayNotYet = [$day->month, $day->day] < [$dateOfBirth->month, $dateOfBirth->day];

        return $birthdayNotYet ? $age - 1 : $age;
    }
}
