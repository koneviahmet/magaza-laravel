<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Pricing;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Shared\Tax\VatCalculator;
use App\Domain\Shared\ValueObjects\Money;
use Carbon\CarbonInterface;

/**
 * Varyantın fiyat görünümü: liste, efektif (indirim tarihleri dahil), KDV.
 * Faz 10'da kampanyalar PriceResolver üzerinden eklenecek.
 */
final readonly class VariantPrice
{
    public function __construct(private ProductVariant $variant) {}

    public function list(): Money
    {
        return $this->variant->price;
    }

    public function isOnSale(?CarbonInterface $at = null): bool
    {
        $at ??= now();
        $sale = $this->variant->sale_price;

        return $sale !== null
            && $sale->lessThan($this->variant->price)
            && ($this->variant->sale_starts_at === null || $this->variant->sale_starts_at->lte($at))
            && ($this->variant->sale_ends_at === null || $this->variant->sale_ends_at->gt($at));
    }

    public function effective(?CarbonInterface $at = null): Money
    {
        return $this->isOnSale($at) ? $this->variant->sale_price : $this->variant->price;
    }

    /** İndirim yüzdesi (tam sayı, aşağı yuvarlanmış): %25 */
    public function discountPercent(?CarbonInterface $at = null): int
    {
        if (! $this->isOnSale($at)) {
            return 0;
        }

        $list = $this->list()->amount;

        return intdiv(($list - $this->effective($at)->amount) * 100, max($list, 1));
    }

    public function vat(?CarbonInterface $at = null): Money
    {
        $rate = $this->variant->product->vat_rate;

        return store()->pricesIncludeVat()
            ? VatCalculator::vatFromGross($this->effective($at), $rate)
            : $this->effective($at)->percentage($rate);
    }

    /** Müşterinin ödeyeceği KDV dahil tutar. */
    public function gross(?CarbonInterface $at = null): Money
    {
        return store()->pricesIncludeVat()
            ? $this->effective($at)
            : VatCalculator::grossFromNet($this->effective($at), $this->variant->product->vat_rate);
    }
}
