<?php

namespace App\Domain\Input;

/** US ZIP codes: 5 digits or ZIP+4. */
final class PostalCode
{
    public const PATTERN = '/^\d{5}(-\d{4})?$/';

    public static function valid(?string $zip): bool
    {
        return preg_match(self::PATTERN, trim((string) $zip)) === 1;
    }
}
