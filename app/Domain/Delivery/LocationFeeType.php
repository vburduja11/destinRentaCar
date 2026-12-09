<?php

namespace App\Domain\Delivery;

enum LocationFeeType: string
{
    case Free = 'free';
    case Flat = 'flat';   // airports: rule 15 airport fee unless the place sets its own
    case Zone = 'zone';   // custom address: delivery zone by distance
    case Quote = 'quote';

    public function label(): string
    {
        return match ($this) {
            self::Free => 'Free',
            self::Flat => 'Flat fee',
            self::Zone => 'By delivery zone',
            self::Quote => 'Quote only',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $t) => [$t->value => $t->label()])->all();
    }
}
