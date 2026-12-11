<?php

namespace App\Domain\Input;

use Illuminate\Support\Str;

/**
 * People's names (fix/input-validation): trimmed, single spaces, letters plus space ' - . only. Smart capitals only
 * when the whole name was typed in one case ("SAM R. ORTIZ", "ronald mcdonald"); a mixed-case name is kept as
 * typed so McDonald, O'Neil and van der Berg are never broken.
 */
final class Names
{
    public const PATTERN = "/^[\\p{L}\\p{M}][\\p{L}\\p{M} '\\-.]*$/u";

    public static function clean(?string $typed): string
    {
        $name = str_replace(['’', '‘', '`'], "'", (string) $typed);
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        if ($name === '' || (mb_strtolower($name) !== $name && mb_strtoupper($name) !== $name)) {
            return $name;
        }

        return implode(' ', array_map(self::word(...), explode(' ', mb_strtolower($name))));
    }

    public static function valid(?string $name): bool
    {
        return preg_match(self::PATTERN, self::clean($name)) === 1;
    }

    /**
     * Same person? Ignores case, accents, punctuation and middle names: first and last names must agree.
     * Used to flag (never block) a license, policy or card name that differs from the driver.
     */
    public static function matches(?string $a, ?string $b): bool
    {
        $x = self::tokens($a);
        $y = self::tokens($b);
        if ($x === [] || $y === []) {
            return false;
        }
        if (count($x) === 1 || count($y) === 1) {
            return $x === $y;
        }

        return $x[0] === $y[0] && end($x) === end($y);
    }

    /** @return list<string> */
    private static function tokens(?string $name): array
    {
        $plain = mb_strtolower(Str::ascii((string) $name));
        $plain = (string) preg_replace('/[^a-z ]+/', ' ', str_replace("'", '', $plain));

        return array_values(array_filter(explode(' ', $plain), fn ($t) => $t !== ''));
    }

    private static function word(string $word): string
    {
        // Capital after each hyphen and apostrophe: Anne-Marie, O'Neil.
        $word = (string) preg_replace_callback("/(^|[-'])(\\p{L})/u", fn ($m) => $m[1].mb_strtoupper($m[2]), $word);

        // McDonald, McKenzie.
        return (string) preg_replace_callback('/^Mc(\p{L})/u', fn ($m) => 'Mc'.mb_strtoupper($m[1]), $word);
    }
}
