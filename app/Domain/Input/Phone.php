<?php

namespace App\Domain\Input;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumber;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;

/**
 * Phone numbers (fix/input-validation): stored in E.164 (+18506299209), shown as (850) 629-9209 for US numbers and
 * +44 7400 123456 for others, dialled with tel:+18506299209. Only real, possible mobile or fixed-line numbers.
 */
final class Phone
{
    public const DEFAULT_COUNTRY = 'US';

    private const TYPES = [PhoneNumberType::MOBILE, PhoneNumberType::FIXED_LINE, PhoneNumberType::FIXED_LINE_OR_MOBILE];

    /** E.164, or null when it is not a real mobile or fixed-line number. */
    public static function toE164(?string $typed, string $country = self::DEFAULT_COUNTRY): ?string
    {
        $number = self::parse($typed, $country);

        return $number === null ? null : PhoneNumberUtil::getInstance()->format($number, PhoneNumberFormat::E164);
    }

    public static function valid(?string $typed, string $country = self::DEFAULT_COUNTRY): bool
    {
        return self::parse($typed, $country) !== null;
    }

    /** For people: (850) 629-9209 in the US, international format elsewhere. Old values that never parsed show as typed. */
    public static function display(?string $stored): string
    {
        $stored = trim((string) $stored);
        $number = $stored === '' ? null : self::parse($stored, self::DEFAULT_COUNTRY);
        if ($number === null) {
            return $stored;
        }
        $util = PhoneNumberUtil::getInstance();

        return $util->getRegionCodeForNumber($number) === 'US'
            ? $util->format($number, PhoneNumberFormat::NATIONAL)
            : $util->format($number, PhoneNumberFormat::INTERNATIONAL);
    }

    /** tel: link with E.164 (or the digits as stored when it never parsed). */
    public static function tel(?string $stored): string
    {
        $e164 = self::toE164($stored);

        return 'tel:'.($e164 ?? preg_replace('/[^0-9+]/', '', (string) $stored));
    }

    private static function parse(?string $typed, string $country): ?PhoneNumber
    {
        $typed = trim((string) $typed);
        if ($typed === '' || preg_match('/[a-z]/i', $typed)) {
            return null;
        }
        $util = PhoneNumberUtil::getInstance();
        try {
            $number = $util->parse($typed, strtoupper($country) ?: self::DEFAULT_COUNTRY);
        } catch (NumberParseException) {
            return null;
        }

        return $util->isValidNumber($number) && in_array($util->getNumberType($number), self::TYPES, true) ? $number : null;
    }
}
