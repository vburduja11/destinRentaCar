<?php

namespace App\Domain\Reservations;

use DateTimeInterface;

/** Every started 24 hours is a day, one day at least. Counted on real (UTC) time, so DST never adds or drops an hour. */
final class RentalDays
{
    public static function between(DateTimeInterface $pickup, DateTimeInterface $return): int
    {
        $minutes = intdiv(max(0, $return->getTimestamp() - $pickup->getTimestamp()), 60);

        return max(1, intdiv($minutes + 1439, 1440));
    }
}
