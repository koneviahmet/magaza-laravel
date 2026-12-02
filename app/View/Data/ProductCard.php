<?php

declare(strict_types=1);

namespace App\View\Data;

use App\Domain\Catalog\Models\Badge;
use App\Domain\Catalog\Models\Product;
use App\Domain\Promotion\Queries\PublicCampaigns;
use App\Settings\CatalogSettings;

/**
 * Tema-bağımsız ürün kartı verisi. Temalar modele değil bu sözleşmeye bağlanır.
 */
final readonly class ProductCard
{
    /**
     * @param  list<array{name: string, color: string}>  $badges
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $url,
        public ?Image $image,
        public string $price,
        public ?string $listPrice,
        public int $discountPercent,
        public bool $priceFrom,
        public bool $inStock,
        public bool $backorder,
        public array $badges,
        public ?float $rating,
        public int $reviewsCount,
        /** @var array{label: string, url: string|null}|null Sitede gösterilen otomatik kampanya */
        public ?array $campaign = null,
    ) {}

    public static function fromProduct(Product $product): self
    {
        $variant = $product->defaultVariant;
        $pricing = $variant?->pricing();
        $name = (string) $product->getTranslation('name', app()->getLocale());

        $badges = $product->badges
            ->filter(function (Badge $b): bool {
                $pivot = $b->getRelation('pivot'); // badge_product: starts_at, ends_at

                return $b->is_active
                    && ($pivot->starts_at === null || now()->gte($pivot->starts_at))
                    && ($pivot->ends_at === null || now()->lt($pivot->ends_at));
            })
            ->map(fn (Badge $b): array => ['name' => (string) $b->getTranslation('name', app()->getLocale()), 'color' => (string) $b->color])
            ->values()->all();

        $newDays = resolve(CatalogSettings::class)->new_badge_days;
        if ($newDays > 0 && $product->published_at?->gt(now()->subDays($newDays)) && collect($badges)->doesntContain('name', 'Yeni')) {
            array_unshift($badges, ['name' => __s('Yeni'), 'color' => '#2563eb']);
        }

        $card = new self(
            id: $product->id,
            name: $name,
            url: route('store.product', $product->slug),
            image: Image::fromMedia($product->getFirstMedia('gallery'), $name),
            price: ($product->min_price ?? $variant?->price)?->format() ?? '',
            listPrice: $pricing?->isOnSale() ? $pricing->list()->format() : null,
            discountPercent: $pricing?->discountPercent() ?? 0,
            priceFrom: $product->max_price !== null && $product->min_price !== null && ! $product->max_price->equals($product->min_price),
            inStock: $product->in_stock,
            backorder: $variant !== null && $variant->track_stock && $variant->stock_quantity <= 0 && $variant->allow_backorder,
            badges: array_values($badges),
            rating: $product->rating_average !== null ? $product->rating_average / 100 : null,
            reviewsCount: (int) $product->getAttribute('reviews_count'),
            campaign: resolve(PublicCampaigns::class)->badgeFor($product, $pricing?->isOnSale() ?? false),
        );

        // Tema/eklenti süzgeci (Faz 21.1): sunum değişebilir, fiyat/stok/adres değişemez.
        $filtered = hook_filter('product.card', $card, $product);

        return $filtered instanceof self && $filtered->sameCommerceData($card) ? $filtered : $card;
    }

    /** @param string $color #RRGGBB */
    public function withBadge(string $name, string $color = '#1c1917'): self
    {
        $color = preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#1c1917';

        return new self($this->id, $this->name, $this->url, $this->image, $this->price, $this->listPrice, $this->discountPercent, $this->priceFrom,
            $this->inStock, $this->backorder, [...$this->badges, ['name' => mb_substr(strip_tags($name), 0, 30), 'color' => $color]], $this->rating, $this->reviewsCount, $this->campaign);
    }

    private function sameCommerceData(self $original): bool
    {
        return [$this->id, $this->url, $this->price, $this->listPrice, $this->discountPercent, $this->priceFrom, $this->inStock, $this->backorder]
            === [$original->id, $original->url, $original->price, $original->listPrice, $original->discountPercent, $original->priceFrom, $original->inStock, $original->backorder];
    }
}
