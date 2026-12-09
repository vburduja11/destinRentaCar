<?php

namespace App\Domain\Fleet;

/** Running costs for "Money from this car" (Notion I2 vehicle_costs). */
enum VehicleCostType: string
{
    case Service = 'service';
    case Repair = 'repair';
    case Tires = 'tires';
    case Insurance = 'insurance';
    case Registration = 'registration';
    case Cleaning = 'cleaning';
    case Other = 'other';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
