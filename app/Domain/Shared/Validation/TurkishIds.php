<?php

declare(strict_types=1);

namespace App\Domain\Shared\Validation;

/** TC Kimlik No ve Vergi Kimlik No algoritma doğrulaması. */
final class TurkishIds
{
    public static function isValidTckn(string $value): bool
    {
        if (! preg_match('/^[1-9]\d{10}$/', $value)) {
            return false;
        }

        $d = array_map(intval(...), str_split($value));
        $odd = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
        $even = $d[1] + $d[3] + $d[5] + $d[7];

        return ((($odd * 7) - $even) % 10 + 10) % 10 === $d[9]
            && array_sum(array_slice($d, 0, 10)) % 10 === $d[10];
    }

    public static function isValidVkn(string $value): bool
    {
        if (! preg_match('/^\d{10}$/', $value)) {
            return false;
        }

        $d = array_map(intval(...), str_split($value));
        $sum = 0;

        for ($i = 0; $i < 9; $i++) {
            $t = ($d[$i] + 10 - ($i + 1)) % 10;
            $p = $t === 9 ? 9 : ($t * (2 ** (9 - $i))) % 9;
            $sum += $p;
        }

        return (10 - ($sum % 10)) % 10 === $d[9];
    }

    /** +90 5xx xxx xx xx biçimine normalize; geçersizse null. */
    public static function normalizePhone(string $value): ?string
    {
        $digits = preg_replace('/\D+/', '', $value) ?? '';
        $digits = preg_replace('/^(0090|90|0)/', '', $digits) ?? '';

        return preg_match('/^[2-5]\d{9}$/', $digits) ? '+90'.$digits : null;
    }
}
