<?php

namespace App\Service;

final class PhoneNumber
{
    /**
     * Приводит номер к виду +79991234567. Номера без кода страны считаются российскими.
     */
    public static function normalize(string $input): ?string
    {
        if (!preg_match('/^[\d\s()+.-]+$/', $input)) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $input);

        if (!str_starts_with(trim($input), '+')) {
            if (11 === \strlen($digits) && '8' === $digits[0]) {
                $digits = '7'.substr($digits, 1);
            } elseif (10 === \strlen($digits)) {
                $digits = '7'.$digits;
            }
        }

        return preg_match('/^(7\d{10}|[1-689]\d{9,14})$/', $digits) ? '+'.$digits : null;
    }

    public static function format(string $phone): string
    {
        return preg_replace('/^\+7(\d{3})(\d{3})(\d{2})(\d{2})$/', '+7 $1 $2-$3-$4', $phone);
    }
}
