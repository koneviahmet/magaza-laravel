<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Support;

/** Kupon kodu normalleştirme ve üretimi. Türkçe i/ı/İ yerel ayardan bağımsız I'ya çevrilir. */
final class CouponCode
{
    /** Karışabilen karakterler (0/O, 1/I/L) yok. */
    public const string ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function normalize(?string $code): string
    {
        $code = strtr(trim((string) $code), ['i' => 'I', 'ı' => 'I', 'İ' => 'I', 'ş' => 'S', 'Ş' => 'S', 'ğ' => 'G', 'Ğ' => 'G', 'ü' => 'U', 'Ü' => 'U', 'ö' => 'O', 'Ö' => 'O', 'ç' => 'C', 'Ç' => 'C']);

        return substr((string) preg_replace('/[^A-Z0-9-]/', '', strtoupper($code)), 0, 32);
    }

    public static function random(int $length = 10, string $prefix = ''): string
    {
        $out = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[random_int(0, $max)];
        }

        return self::normalize($prefix).$out;
    }
}
