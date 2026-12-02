<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Queries;

use App\Domain\Catalog\Models\Product;
use App\Domain\Promotion\Enums\PromotionType;
use App\Domain\Promotion\Models\Promotion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;

/**
 * Sitede gösterilen kampanyalar (/kampanyalar, ürün rozeti). Yalnızca "sitede göster" işaretli ve çalışan kampanyalar.
 *
 * Rozet kuralı — yanıltıcı olmamak için gerçeğin ALT kümesi: yalnızca otomatik kampanya ve ürünün kendisi, markası veya
 * BİRİNCİL kategorisi kapsamdaysa (birincil kategori her zaman ürünün kategorilerindedir → sepet motoru da uygular).
 * İndirimli ürünleri hariç tutan kampanya, indirimdeki ürüne rozet koymaz.
 */
final class PublicCampaigns
{
    public const string CACHE_KEY = 'promotions:public:v1';

    /** @var array{has_public: bool, rules: list<array{id: int, label: string, slug: string|null, product_ids: list<int>, category_ids: list<int>, brand_ids: list<int>, exclude_sale: bool, starts_at: string|null, ends_at: string|null}>}|null */
    private ?array $payload = null;

    /** @return Collection<int, Promotion> */
    public function all(): Collection
    {
        return Promotion::query()->running()->where('is_public', true)->whereNotNull('slug')
            ->orderBy('ends_at')->orderBy('priority')->orderBy('id')->get();
    }

    public function findBySlug(string $slug): ?Promotion
    {
        return Promotion::query()->running()->where('is_public', true)->where('slug', $slug)->first();
    }

    /** Alt bilgideki "Kampanyalar" bağlantısı için — önbellekten, sorgusuz. */
    public function exists(): bool
    {
        return $this->payload()['has_public'];
    }

    /** @return Builder<Product> Kampanya kapsamındaki görünür ürünler (kapsam boşsa tümü) */
    public function productsFor(Promotion $promotion): Builder
    {
        $products = array_map(intval(...), $promotion->product_ids ?? []);
        $categories = array_map(intval(...), $promotion->category_ids ?? []);
        $brands = array_map(intval(...), $promotion->brand_ids ?? []);

        return Product::query()->visible()
            ->when($products !== [] || $categories !== [] || $brands !== [], fn (Builder $q) => $q->where(function (Builder $w) use ($products, $categories, $brands): void {
                $w->whereIn('products.id', $products === [] ? [0] : $products)
                    ->orWhereHas('categories', fn (Builder $c) => $c->whereIn('categories.id', $categories === [] ? [0] : $categories))
                    ->orWhereIn('brand_id', $brands === [] ? [0] : $brands);
            }));
    }

    /** @return array{label: string, url: string|null}|null */
    public function badgeFor(Product $product, bool $onSale): ?array
    {
        $now = now();

        foreach ($this->badgeRules() as $rule) {
            if (($rule['starts_at'] !== null && Date::parse($rule['starts_at'])->gt($now)) || ($rule['ends_at'] !== null && Date::parse($rule['ends_at'])->lte($now))) {
                continue;
            }
            if ($rule['exclude_sale'] && $onSale) {
                continue;
            }

            $unscoped = $rule['product_ids'] === [] && $rule['category_ids'] === [] && $rule['brand_ids'] === [];
            $covered = $unscoped
                || in_array($product->id, $rule['product_ids'], true)
                || ($product->primary_category_id !== null && in_array($product->primary_category_id, $rule['category_ids'], true))
                || ($product->brand_id !== null && in_array($product->brand_id, $rule['brand_ids'], true));

            if ($covered) {
                return ['label' => $rule['label'], 'url' => $rule['slug'] !== null ? route('store.campaign', $rule['slug']) : null];
            }
        }

        return null;
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return list<array{id: int, label: string, slug: string|null, product_ids: list<int>, category_ids: list<int>, brand_ids: list<int>, exclude_sale: bool, starts_at: string|null, ends_at: string|null}> */
    private function badgeRules(): array
    {
        return $this->payload()['rules'];
    }

    /**
     * Tarih aralığı istek anında denetlenir; önbellek kampanya kaydedilince temizlenir, en geç 10 dk'da yenilenir.
     *
     * @return array{has_public: bool, rules: list<array{id: int, label: string, slug: string|null, product_ids: list<int>, category_ids: list<int>, brand_ids: list<int>, exclude_sale: bool, starts_at: string|null, ends_at: string|null}>}
     */
    private function payload(): array
    {
        return $this->payload ??= Cache::remember(self::CACHE_KEY, 600, fn (): array => [
            'has_public' => Promotion::query()->running()->where('is_public', true)->whereNotNull('slug')->exists(),
            'rules' => array_values(Promotion::query()
                ->where('is_active', true)->where('is_public', true)->where('type', PromotionType::Automatic)
                ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                ->where(fn (Builder $q) => $q->whereNull('usage_limit')->orWhereColumn('usage_count', '<', 'usage_limit'))
                ->orderBy('priority')->orderBy('id')->get()
                ->map(fn (Promotion $p): array => [
                    'id' => $p->id,
                    'label' => $p->label,
                    'slug' => $p->slug,
                    'product_ids' => array_map(intval(...), $p->product_ids ?? []),
                    'category_ids' => array_map(intval(...), $p->category_ids ?? []),
                    'brand_ids' => array_map(intval(...), $p->brand_ids ?? []),
                    'exclude_sale' => $p->exclude_sale_items,
                    'starts_at' => $p->starts_at?->toIso8601String(),
                    'ends_at' => $p->ends_at?->toIso8601String(),
                ])->all()),
        ]);
    }
}
