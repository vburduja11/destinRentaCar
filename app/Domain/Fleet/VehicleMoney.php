<?php

namespace App\Domain\Fleet;

use App\Domain\Reports\Reports;
use App\Models\Reservation;
use App\Models\Vehicle;
use App\Support\LocalTime;

/**
 * "Money from this car · {year} so far" (Figma A09b). Earned is what was paid on this car's bookings this year,
 * less refunds (the same count as Reports › Vehicles). Days rented are the days of trips it went out on this year.
 *
 * @phpstan-type Money array{earned: int, costs: int, net: int, days: int, utilisation: int, period: string, year: int}
 */
class VehicleMoney
{
    public function __construct(private readonly Reports $reports) {}

    /** @return Money */
    public function forYear(Vehicle $vehicle): array
    {
        $now = LocalTime::now();
        $start = $now->copy()->startOfYear();
        $end = $now->copy()->startOfDay()->addDay();

        $costs = (int) $vehicle->costs()->whereBetween('incurred_on', [$start->toDateString(), $now->toDateString()])->sum('amount_cents');
        $ids = Reservation::query()->where('vehicle_id', $vehicle->id)->pluck('id')->all();
        $earned = $ids === [] ? 0 : $this->reports->revenue($start->copy()->utc(), $end->copy()->utc(), $ids);
        $days = (int) Reservation::query()->where('vehicle_id', $vehicle->id)->whereIn('status', Reports::RENTED)
            ->where('pickup_at', '>=', $start->copy()->utc())->where('pickup_at', '<', $end->copy()->utc())->sum('days');
        $daysSoFar = max(1, (int) $start->diffInDays($now) + 1);

        return [
            'earned' => $earned,
            'costs' => $costs,
            'net' => $earned - $costs,
            'days' => $days,
            'utilisation' => min(100, (int) round($days / $daysSoFar * 100)),
            'period' => $start->format('M j').' – '.$now->format('M j'),
            'year' => $now->year,
        ];
    }
}
