<?php

declare(strict_types=1);

namespace App\Domain\Cart\Data;

use App\Domain\Shared\ValueObjects\Money;

/**
 * Sepet/sipariş toplamları — ekranda gösterilen ve siparişe yazılan tutar AYNI sınıftan çıkar.
 */
final readonly class CartTotals
{
    /**
     * @param  list<CartLine>  $lines
     * @param  list<array{rate: int, base: int, vat: int}>  $vatBreakdown  base/vat kuruş
     * @param  list<array{promotion_id: int, label: string, code: string|null, target: string, amount: Money}>  $adjustments  uygulanan indirimler
     * @param  array{missing: Money, percent: int, label: string}|null  $nextTier  kademeli kampanyada bir sonraki kademeye kalan tutar
     */
    public function __construct(
        public array $lines,
        public Money $subtotal,
        public Money $discountTotal,
        public Money $shippingTotal,
        public Money $giftWrapTotal,
        public Money $paymentFeeTotal,
        public Money $vatTotal,
        public Money $grandTotal,
        public array $vatBreakdown,
        public int $itemCount,
        public int $weightGrams,
        public array $adjustments = [],
        public ?string $couponCode = null,
        public ?string $couponMessage = null,
        public ?array $nextTier = null,
    ) {}

    /** Özet ekranları için uygulanan indirim satırları (biçimlenmiş). @return list<array{label: string, amount: string}> */
    /** @return list<array{label: string, amount: string}> */
    public function discountRows(): array
    {
        return array_values(array_map(fn (array $a): array => [
            'label' => $a['label'].($a['code'] !== null ? " ({$a['code']})" : ''),
            'amount' => '−'.$a['amount']->format(),
        ], array_filter($this->adjustments, fn (array $a): bool => ! $a['amount']->isZero())));
    }

    public function isEmpty(): bool
    {
        return $this->lines === [];
    }

    public function hasProblems(): bool
    {
        foreach ($this->lines as $line) {
            if (! $line->isPurchasable()) {
                return true;
            }
        }

        return false;
    }

    /** Onay adımında gösterilen toplamların özeti: sipariş anında değişmişse müşteriye yeniden gösterilir. */
    public function quoteHash(): string
    {
        $parts = array_map(fn (CartLine $l): string => "{$l->variant->id}x{$l->quantity}@{$l->unitPrice->amount}", $this->lines);

        return hash('sha256', implode('|', [...$parts, $this->shippingTotal->amount, $this->giftWrapTotal->amount, $this->paymentFeeTotal->amount, $this->grandTotal->amount]));
    }
}
