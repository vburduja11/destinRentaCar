<?php

namespace App\Domain\Input;

/** Driver's license numbers: trimmed, uppercased, spaces removed; letters, numbers and dashes only. */
final class LicenseNumber
{
    public static function normalise(?string $typed): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/', '', trim((string) $typed)));
    }

    public static function valid(?string $number, int $min, int $max): bool
    {
        $number = self::normalise($number);

        return preg_match('/^[A-Z0-9-]+$/', $number) === 1 && strlen($number) >= $min && strlen($number) <= $max;
    }
}
