<?php

declare(strict_types=1);

namespace App\Domain\Shared\Tax;

use App\Domain\Shared\ValueObjects\Money;

/**
 * KDV hesapları. Oran yüzde olarak tamsayıdır (20 = %20).
 * Türkiye'de fiyatlar genelde KDV dahil (brüt) girilir.
 */
final class VatCalculator
{
    /** KDV dahil fiyatın içindeki KDV: 120,00 ₺ (%20) → 20,00 ₺ */
    public static function vatFromGross(Money $gross, int $rate): Money
    {
        return $gross->multiplyRatio($rate, 100 + $rate);
    }

    /** KDV hariç tutar: 120,00 ₺ (%20) → 100,00 ₺ */
    public static function netFromGross(Money $gross, int $rate): Money
    {
        return $gross->subtract(self::vatFromGross($gross, $rate));
    }

    /** KDV hariç tutara KDV ekler: 100,00 ₺ (%20) → 120,00 ₺ */
    public static function grossFromNet(Money $net, int $rate): Money
    {
        return $net->add($net->percentage($rate));
    }
}
