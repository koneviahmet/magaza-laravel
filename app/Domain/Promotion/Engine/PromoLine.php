<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Engine;

/** Motor girdisi: bir sepet satırı. Tutarlar kuruş (KDV dahil). */
final readonly class PromoLine
{
    /** @param list<int> $categoryIds */
    public function __construct(
        public int $key,
        public int $productId,
        public array $categoryIds,
        public ?int $brandId,
        public int $unitPrice,
        public int $quantity,
        public bool $onSale = false,
    ) {}

    public function total(): int
    {
        return $this->unitPrice * $this->quantity;
    }
}
