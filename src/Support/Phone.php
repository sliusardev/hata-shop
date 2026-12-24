<?php

namespace HataShop\Support;

/**
 * A phone as an order stores it: `+` and digits.
 */
final class Phone
{
    /**
     * Ukrainian numbers in any usual form (`067 123-45-67`, `80671234567`, `380671234567`) become `+380671234567`; any
     * other needs its `+` and 10 to 15 digits. Null for what is no phone.
     */
    public static function normalize(string $value): ?string
    {
        $value = trim($value);

        if (preg_match('/^\+?[0-9 ().\-]+$/D', $value) !== 1) {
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
