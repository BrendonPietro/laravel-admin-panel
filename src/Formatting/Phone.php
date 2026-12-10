<?php

namespace BrendonPietro\AdminPanel\Formatting;

/**
 * Brazilian phone numbers as the forms' phone mask takes them: area code +
 * number, stored as digits (19971193794).
 */
final class Phone
{
    /**
     * The digits without the country code or a trunk 0, as numbers are often
     * pasted: "+55 19 97119-3794", "5519971193794" and "019 97119-3794" are
     * all 19971193794. Eleven digits starting with 55 are kept: 55 is also an
     * area code.
     */
    public static function digits(?string $value): string
    {
        $value = (string) $value;
        $digits = (string) preg_replace('/\D/', '', $value);

        if (preg_match('/^\s*\+\s*55/', $value) || (str_starts_with($digits, '55') && in_array(strlen($digits), [12, 13], true))) {
            return substr($digits, 2);
        }

        return ltrim($digits, '0');
    }

    /**
     * (19) 97119-3794 or (19) 3234-5678; other lengths as digits.
     */
    public static function format(?string $value): string
    {
        $digits = self::digits($value);

        return match (strlen($digits)) {
            10 => sprintf('(%s) %s-%s', substr($digits, 0, 2), substr($digits, 2, 4), substr($digits, 6)),
            11 => sprintf('(%s) %s-%s', substr($digits, 0, 2), substr($digits, 2, 5), substr($digits, 7)),
            default => $digits,
        };
    }
}
