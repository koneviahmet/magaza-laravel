<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Engine;

/** Motor girdisi: sepet. `isFirstOrder` null = bilinmiyor (misafir; sipariş anında kontrol edilir). */
final readonly class PromoContext
{
    /** @param list<PromoLine> $lines */
    public function __construct(
        public array $lines,
        public int $shipping = 0,
        public ?bool $isFirstOrder = null,
    ) {}

    public function subtotal(): int
    {
        return array_sum(array_map(fn (PromoLine $l): int => $l->total(), $this->lines));
    }
}
