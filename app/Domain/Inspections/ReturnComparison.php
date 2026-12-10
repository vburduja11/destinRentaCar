<?php

namespace App\Domain\Inspections;

use App\Models\Inspection;
use App\Models\InspectionDamage;
use Illuminate\Support\Collection;

final readonly class ReturnComparison
{
    /**
     * @param  Collection<int, InspectionDamage>  $newDamages
     * @param  list<ChargeLine>  $charges
     */
    public function __construct(
        public Inspection $pickup,
        public Inspection $return,
        public int $milesDriven,
        public ?int $milesAllowed,
        public int $fuelQuartersDown,
        public bool $cleaningWorse,
        public Collection $newDamages,
        public array $charges,
    ) {}
}
