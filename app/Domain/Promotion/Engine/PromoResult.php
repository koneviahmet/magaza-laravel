<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Engine;

/** Motor çıktısı. Tüm tutarlar kuruş; satır indirimi satır toplamını, kargo indirimi kargoyu aşmaz. */
final readonly class PromoResult
{
    /**
     * @param  array<int, int>  $lineDiscounts  satır anahtarı => indirim
     * @param  list<array{rule: Rule, amount: int, lines: array<int, int>, shipping: int}>  $applied
     * @param  list<array{rule: Rule, reason: string}>  $rejected
     */
    public function __construct(
        public array $lineDiscounts,
        public int $shippingDiscount,
        public array $applied,
        public array $rejected,
    ) {}

    public function total(): int
    {
        return array_sum($this->lineDiscounts) + $this->shippingDiscount;
    }

    public function rejectionFor(string $code): ?string
    {
        foreach ($this->rejected as $r) {
            if ($r['rule']->couponCode === $code) {
                return $r['reason'];
            }
        }

        return null;
    }
}
