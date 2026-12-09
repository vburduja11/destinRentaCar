<?php

namespace App\Domain\Fleet;

use App\Models\Vehicle;

/** "24 cars · 18 out now · 4 ready · 2 in maintenance" (Figma A09 header). Retired cars don't count. */
class FleetSummary
{
    public function line(): string
    {
        $counts = Vehicle::query()
            ->where('status', '!=', VehicleStatus::Retired->value)
            ->selectRaw('status, count(*) as n')->groupBy('status')
            ->pluck('n', 'status');

        $total = (int) $counts->sum();

        return implode(' · ', [
            $total.' '.str('car')->plural($total),
            ((int) ($counts[VehicleStatus::Rented->value] ?? 0)).' out now',
            ((int) ($counts[VehicleStatus::Available->value] ?? 0)).' ready',
            ((int) ($counts[VehicleStatus::Maintenance->value] ?? 0)).' in maintenance',
        ]);
    }
}
