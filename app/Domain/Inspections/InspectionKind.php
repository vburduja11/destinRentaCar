<?php

namespace App\Domain\Inspections;

enum InspectionKind: string
{
    case Pickup = 'pickup';
    case Return = 'return';

    public function label(): string
    {
        return $this === self::Pickup ? 'Pickup' : 'Return';
    }
}
