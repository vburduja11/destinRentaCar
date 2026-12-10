<?php

namespace App\Domain\Inspections;

/** Fuel is always recorded and shown as E, 1/4, 1/2, 3/4 or F (rule 9, CLAUDE.md). Stored as quarters of a tank. */
enum Fuel: int
{
    case Empty = 0;
    case Quarter = 1;
    case Half = 2;
    case ThreeQuarter = 3;
    case Full = 4;

    public function label(): string
    {
        return ['E', '1/4', '1/2', '3/4', 'F'][$this->value];
    }

    public static function fromLabel(string $label): ?self
    {
        $index = array_search($label, ['E', '1/4', '1/2', '3/4', 'F'], true);

        return $index === false ? null : self::from($index);
    }

    /** How many quarters of a tank this level is above $other (0 when not above). */
    public function quartersAbove(self $other): int
    {
        return max(0, $this->value - $other->value);
    }
}
