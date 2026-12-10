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

    /** "$1,234.50", "25" or "25.5" typed by staff to integer cents; null when empty or not a dollar amount. */
    public static function parse(?string $typed): ?int
    {
        $clean = str_replace([',', '$', ' '], '', (string) $typed);
        if ($clean === '' || preg_match('/^\d{1,7}(\.\d{1,2})?$/', $clean) !== 1) {
            return null;
        }
        [$dollars, $cents] = array_pad(explode('.', $clean), 2, '0');

        return (int) $dollars * 100 + (int) str_pad($cents, 2, '0');
    }
}
