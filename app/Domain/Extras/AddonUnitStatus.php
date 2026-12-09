<?php

namespace App\Domain\Extras;

/** Status of one physical extra (Notion I2 addon_units). "In use" comes from bookings, not from here. */
enum AddonUnitStatus: string
{
    case Available = 'available';
    case Cleaning = 'cleaning';
    case Damaged = 'damaged';
    case Retired = 'retired';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::Cleaning => 'warning',
            self::Damaged => 'error',
            self::Retired => 'neutral',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
