<?php

namespace HataShop\Support;

/**
 * A phone as an order stores it: `+` and digits.
 */
final class Phone
{
    /**
     * Ukrainian numbers in any usual form (`067 123-45-67`, `80671234567`, `380671234567`) become `+380671234567`; any
     * other needs its `+` (or `00`) and 10 to 15 digits. Null for what is no phone. A number pasted from a page or a contact
     * card may carry typographic spaces and dashes and invisible marks.
     */
    public static function normalize(string $value): ?string
    {
        // null for a text that is not UTF-8
        $value = trim((string) preg_replace(['/[\p{Cf}\x{FE00}-\x{FE0F}]+/u', '/[\p{Z}\t]+/u', '/[\p{Pd}\x{2212}]/u', '/^\s*00/'], ['', ' ', '-', '+'], $value));

        if (preg_match('~^\+?[0-9 ()./\-]+$~D', $value) !== 1) {
            return null;
        }

        $digits = (string) preg_replace('/\D/', '', $value);

        if (! str_starts_with($value, '+')) {
            return preg_match('/^(?:38|8)?(0\d{9})$/D', $digits, $parts) === 1 ? '+38'.$parts[1] : null;
        }

        if (str_starts_with($digits, '380')) {
            return strlen($digits) === 12 ? '+'.$digits : null;
        }

        return preg_match('/^[1-9]\d{9,14}$/D', $digits) === 1 ? '+'.$digits : null;
    }
}
