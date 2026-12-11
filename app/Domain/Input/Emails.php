<?php

namespace App\Domain\Input;

/** Email addresses (fix/input-validation): trimmed and lowercased, with a "Did you mean …?" for common domain typos. */
final class Emails
{
    /** Popular mailbox domains in the US (and a few abroad). A domain on this list is never "corrected". */
    public const COMMON = ['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'icloud.com', 'aol.com', 'live.com', 'msn.com',
        'me.com', 'mac.com', 'comcast.net', 'att.net', 'verizon.net', 'sbcglobal.net', 'bellsouth.net', 'cox.net', 'charter.net',
        'ymail.com', 'protonmail.com', 'proton.me', 'gmx.com', 'mail.com', 'aim.com', 'googlemail.com', 'hotmail.co.uk', 'yahoo.co.uk'];

    private const TLD_TYPOS = ['con', 'cmo', 'cm', 'om', 'comm', 'cpm', 'xom', 'vom', 'co'];

    public static function normalise(?string $typed): string
    {
        return mb_strtolower(trim((string) $typed));
    }

    /** The whole address with the domain fixed, or null when it looks right (or unknown). */
    public static function suggest(?string $email): ?string
    {
        $email = self::normalise($email);
        if (substr_count($email, '@') !== 1) {
            return null;
        }
        [$local, $domain] = explode('@', $email);
        if ($local === '' || $domain === '' || in_array($domain, self::COMMON, true)) {
            return null;
        }
        // gmail.con → gmail.com
        $name = strstr($domain, '.', true) ?: $domain;
        $tld = substr($domain, strlen($name) + 1);
        if (in_array($tld, self::TLD_TYPOS, true) && in_array($name.'.com', self::COMMON, true)) {
            return $local.'@'.$name.'.com';
        }
        $best = null;
        $distance = 3;
        foreach (self::COMMON as $known) {
            $d = levenshtein($domain, $known);
            if ($d < $distance) {
                [$best, $distance] = [$known, $d];
            }
        }

        return $best === null || strlen($domain) < 5 ? null : $local.'@'.$best;
    }
}
