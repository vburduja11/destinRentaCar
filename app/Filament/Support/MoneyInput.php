<?php

namespace App\Filament\Support;

use Filament\Forms\Components\TextInput;

/** Dollars on screen, integer cents in the database. */
class MoneyInput
{
    public static function make(string $name): TextInput
    {
        return TextInput::make($name)
            ->prefix('$')->numeric()->minValue(0)->step('0.01')->inputMode('decimal')
            ->formatStateUsing(fn ($state) => $state === null || $state === '' ? null : number_format(((int) $state) / 100, 2, '.', ''))
            ->dehydrateStateUsing(fn ($state) => self::toCents($state));
    }

    public static function toCents(mixed $dollars): ?int
    {
        return blank($dollars) ? null : (int) round(((float) $dollars) * 100);
    }

    public static function format(?int $cents, bool $whole = false): ?string
    {
        if ($cents === null) {
            return null;
        }

        return '$'.number_format($cents / 100, $whole && $cents % 100 === 0 ? 0 : 2);
    }
}
