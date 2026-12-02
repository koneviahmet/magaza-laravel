<?php

declare(strict_types=1);

namespace App\Domain\Cart\Data;

use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Shared\ValueObjects\Money;

/** Fiyatlanmış sepet satırı (KDV dahil tutarlar). */
final readonly class CartLine
{
    /** @param list<string> $problems */
    public function __construct(
        public CartItem $item,
        public ProductVariant $variant,
        public int $quantity,
        public Money $unitPrice,
        public ?Money $unitListPrice,
        public Money $lineTotal,
        public int $vatRate,
        public Money $vatAmount,
        public array $problems,
        public bool $priceChanged,
        public ?Money $discount = null,
    ) {}

    /** Kampanya/kupon indirimi düşülmüş satır tutarı (KDV bunun üzerinden). */
    public function netTotal(): Money
    {
        return $this->discount instanceof Money ? $this->lineTotal->subtract($this->discount) : $this->lineTotal;
    }

    public function isPurchasable(): bool
    {
        return $this->problems === [];
    }
}
