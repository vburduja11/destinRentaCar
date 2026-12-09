<?php

namespace App\Domain\Fleet;

use App\Models\Vehicle;
use App\Support\LocalTime;

/**
 * "Money from this car · {year} so far" (Figma A09b). Earnings and rented days come from bookings,
 * which arrive in Phase 4, so they are zero until then. Costs are real.
 *
 * @phpstan-type Money array{earned: int, costs: int, net: int, days: int, utilisation: int, period: string, year: int}
 */
class VehicleMoney
{
    /** @return Money */
    public function forYear(Vehicle $vehicle): array
    {
        $now = LocalTime::now();
        $start = $now->copy()->startOfYear();

        $costs = (int) $vehicle->costs()->whereBetween('incurred_on', [$start->toDateString(), $now->toDateString()])->sum('amount_cents');
        $earned = 0;
        $days = 0;
        $daysSoFar = max(1, (int) $start->diffInDays($now) + 1);

        return [
            'earned' => $earned,
            'costs' => $costs,
            'net' => $earned - $costs,
            'days' => $days,
            'utilisation' => (int) round($days / $daysSoFar * 100),
            'period' => $start->format('M j').' – '.$now->format('M j'),
            'year' => $now->year,
        ];
    }
}
