<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Engine;

use App\Domain\Promotion\Enums\ActionType;

/** Motor girdisi: bir kampanya/kupon kuralı (veritabanından bağımsız). */
final readonly class Rule
{
    /**
     * @param  array<string, int>  $config  percent | amount | buy+pay | nth+percent | tier{1..5}_min + tier{1..5}_percent
     * @param  list<int>  $productIds  boş = tüm ürünler
     * @param  list<int>  $categoryIds
     * @param  list<int>  $brandIds
     */
    public function __construct(
        public int $id,
        public string $label,
        public ActionType $action,
        public array $config,
        public int $priority = 100,
        public bool $exclusive = false,
        public ?string $couponCode = null,
        public array $productIds = [],
        public array $categoryIds = [],
        public array $brandIds = [],
        public bool $excludeSaleItems = false,
        public ?int $minSubtotal = null,
        public ?int $minQuantity = null,
        public bool $firstOrderOnly = false,
        public ?int $maxDiscount = null,
    ) {}

    public const int MAX_TIERS = 5;

    /**
     * Kademeler (kademeli indirim): artan alt sınıra göre sıralı. Config düz tutulur: tier1_min (kuruş), tier1_percent…
     *
     * @return list<array{min: int, percent: int}>
     */
    public function tiers(): array
    {
        $tiers = [];
        for ($i = 1; $i <= self::MAX_TIERS; $i++) {
            $min = (int) ($this->config["tier{$i}_min"] ?? 0);
            $percent = (int) ($this->config["tier{$i}_percent"] ?? 0);
            if ($min > 0 && $percent > 0) {
                $tiers[] = ['min' => $min, 'percent' => min(100, $percent)];
            }
        }
        usort($tiers, fn (array $a, array $b): int => $a['min'] <=> $b['min']);

        return $tiers;
    }

    /** @return array{min: int, percent: int}|null Verilen tutarla ulaşılan en yüksek kademe */
    public function tierFor(int $amount): ?array
    {
        $reached = null;
        foreach ($this->tiers() as $tier) {
            if ($amount >= $tier['min']) {
                $reached = $tier;
            }
        }

        return $reached;
    }

    public function isCoupon(): bool
    {
        return $this->couponCode !== null;
    }

    public function covers(PromoLine $line): bool
    {
        if ($this->excludeSaleItems && $line->onSale) {
            return false;
        }

        if ($this->productIds === [] && $this->categoryIds === [] && $this->brandIds === []) {
            return true;
        }

        return in_array($line->productId, $this->productIds, true)
            || array_intersect($line->categoryIds, $this->categoryIds) !== []
            || ($line->brandId !== null && in_array($line->brandId, $this->brandIds, true));
    }
}
