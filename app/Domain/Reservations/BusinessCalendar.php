<?php

namespace App\Domain\Reservations;

use App\Models\BusinessHour;
use App\Models\Closure;
use App\Support\LocalTime;
use DateTimeInterface;

/** Office hours and closures (Settings › Business hours). With no hours set we are open any time ("Call anytime"). */
class BusinessCalendar
{
    public function hasHours(): bool
    {
        return BusinessHour::query()->exists();
    }

    public function isClosedDay(DateTimeInterface $utc): bool
    {
        return Closure::query()->whereDate('date', LocalTime::fromUtc($utc)->toDateString())->exists();
    }

    public function isOpenAt(DateTimeInterface $utc): bool
    {
        if ($this->isClosedDay($utc)) {
            return false;
        }
        if (! $this->hasHours()) {
            return true;
        }

        $local = LocalTime::fromUtc($utc);
        $day = BusinessHour::query()->firstWhere('weekday', $local->dayOfWeek);
        if ($day === null || $day->is_closed || $day->opens_at === null || $day->closes_at === null) {
            return false;
        }

        $time = $local->format('H:i');

        return $time >= $day->opens_at && $time <= $day->closes_at;
    }
}
