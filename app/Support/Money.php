<?php

namespace App\Support;

/** Integer cents to "$1,234.50" (or "$89" with $whole when there are no cents). */
final class Money
{
    public static function format(?int $cents, bool $whole = false): ?string
    {
        if ($cents === null) {
            return null;
        }

        return '$'.number_format($cents / 100, $whole && $cents % 100 === 0 ? 0 : 2);
    }
}
