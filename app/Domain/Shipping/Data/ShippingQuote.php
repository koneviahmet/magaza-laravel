<?php

declare(strict_types=1);

namespace App\Domain\Shipping\Data;

use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Shipping\Models\ShippingMethod;

/** Bir kargo yönteminin sepet için fiyatı (KDV dahil). */
final readonly class ShippingQuote
{
    public function __construct(
        public ShippingMethod $method,
        public Money $amount,
        public int $vatRate,
        public bool $isFree,
    ) {}
}
