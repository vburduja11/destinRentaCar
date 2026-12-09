<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Times are stored in UTC and shown in the business's display timezone
 * (America/Chicago). Use this class at every boundary between the two.
 */
final class LocalTime
{
    public static function zone(): string
    {
        return config('app.display_timezone');
    }

    /** The current moment on the office wall clock. */
    public static function now(): Carbon
    {
        return Carbon::now()->setTimezone(self::zone());
    }

    /** Convert a stored UTC time to the display timezone. */
    public static function fromUtc(DateTimeInterface $time): Carbon
    {
        return Carbon::instance($time)->setTimezone(self::zone());
    }

    /** Format a stored time for people to read. */
    public static function format(DateTimeInterface $time, string $format = 'D M j, Y g:i A'): string
    {
        return self::fromUtc($time)->format($format);
    }

    /** Parse a wall-clock time typed in Central Time and return it in UTC, ready to store. */
    public static function toUtc(string $wallClock): Carbon
    {
        return Carbon::parse($wallClock, self::zone())->utc();
    }
}
