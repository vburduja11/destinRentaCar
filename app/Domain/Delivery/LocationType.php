<?php

namespace App\Domain\Delivery;

/** Destin places (hub, Dec 9): the office, airports and a custom address. No hotels. */
enum LocationType: string
{
    case Office = 'office';
    case Airport = 'airport';
    case Address = 'address';

    public function label(): string
    {
        return match ($this) {
            self::Office => 'Office',
            self::Airport => 'Airport',
            self::Address => 'Custom address',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $t) => [$t->value => $t->label()])->all();
    }
}
