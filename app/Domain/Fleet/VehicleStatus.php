<?php

namespace App\Domain\Fleet;

/** Car status. Labels and badge tones from Figma A09 Fleet. */
enum VehicleStatus: string
{
    case Available = 'available';
    case Rented = 'rented';
    case Cleaning = 'cleaning';
    case Maintenance = 'maintenance';
    case OutOfService = 'out_of_service';
    case Retired = 'retired';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Ready',
            self::Rented => 'Out',
            self::Cleaning => 'Cleaning',
            self::Maintenance => 'Maintenance',
            self::OutOfService => 'Out of service',
            self::Retired => 'Retired',
        };
    }

    /** Tone of <x-status-badge>. */
    public function tone(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::Rented => 'accent',
            self::Cleaning => 'warning',
            self::Maintenance, self::Retired => 'neutral',
            self::OutOfService => 'error',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
