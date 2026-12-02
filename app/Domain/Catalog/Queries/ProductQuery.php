<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Queries;

use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Settings\CatalogSettings;
use App\View\Data\ProductCard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mağaza listeleme sorgusu: kategori (alt ağaç dahil), marka, özellik filtreleri,
 * fiyat aralığı, stok, arama ve sıralama. Yalnızca görünür ürünler.
 */
final readonly class ProductQuery
{
    public const array SORTS = [
        'onerilen' => 'Önerilen',
        'yeni' => 'En yeniler',
        'fiyat-artan' => 'Fiyat: düşükten yükseğe',
        'fiyat-azalan' => 'Fiyat: yüksekten düşüğe',
        'puan' => 'En çok beğenilenler',
    ];

    /** @var Builder<Product> */
    private Builder $query;

    public function __construct()
    {
        $this->query = Product::query()->visible()->with(['media', 'badges', 'defaultVariant']);
    }

    public function inCategory(Category $category): self
    {
        $ids = Category::query()->whereDescendantOrSelf($category)->where('is_active', true)->pluck('id');
        $this->query->whereHas('categories', fn (Builder $q) => $q->whereIn('categories.id', $ids));

        return $this;
    }

    public function brand(?int $brandId): self
    {
        if ($brandId !== null) {
            $this->query->where('brand_id', $brandId);
        }

        return $this;
    }

    /**
     * Özellik filtreleri: ['material' => ['damla-kehribar'], 'bead_count' => ['33']].
     * Aynı özellik içinde VEYA, özellikler arasında VE. Varyant ekseni değerleri varyantlardan aranır.
     *
     * @param  array<string, list<string>>  $filters
     */
    public function filters(array $filters): self
    {
        foreach ($filters as $code => $slugs) {
            $valueIds = AttributeValue::query()
                ->whereIn('slug', $slugs)
                ->whereHas('attribute', fn (Builder $q) => $q->where('code', $code))
                ->pluck('id');

            if ($valueIds->isEmpty()) {
                continue;
            }

            $this->query->where(fn (Builder $q) => $q
                ->whereHas('attributeValues', fn (Builder $a) => $a->whereIn('attribute_value_id', $valueIds))
                ->orWhereHas('variants', fn (Builder $v) => $v->where('is_active', true)
                    ->whereHas('optionValues', fn (Builder $o) => $o->whereIn('attribute_values.id', $valueIds))));
        }

        return $this;
    }

    /** Fiyat aralığı (kuruş). */
    public function priceBetween(?int $min, ?int $max): self
    {
        $this->query
            ->when($min !== null, fn (Builder $q) => $q->where('max_price', '>=', $min))
            ->when($max !== null, fn (Builder $q) => $q->where('min_price', '<=', $max));

        return $this;
    }

    public function inStockOnly(bool $only = true): self
    {
        if ($only) {
            $this->query->where('in_stock', true);
        }

        return $this;
    }

    public function search(?string $term): self
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $this;
        }

        $normalized = mb_strtolower($term, 'UTF-8');

        if (DB::getDriverName() === 'mysql' && mb_strlen($normalized) >= 3) {
            $words = array_filter(preg_split('/\s+/u', preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $normalized) ?? '') ?: []);
            $boolean = implode(' ', array_map(fn (string $w): string => '+'.$w.'*', $words));
            $this->query->where(fn (Builder $q) => $q
                ->whereFullText('search_text', $boolean, ['mode' => 'boolean'])
                ->orWhere('search_text', 'like', '%'.addcslashes($normalized, '%_').'%'));
        } else {
            $this->query->where('search_text', 'like', '%'.addcslashes($normalized, '%_').'%');
        }

        return $this;
    }

    public function sort(?string $sort): self
    {
        match ($sort) {
            'yeni' => $this->query->latest('published_at'),
            'fiyat-artan' => $this->query->orderBy('min_price'),
            'fiyat-azalan' => $this->query->orderByDesc('max_price'),
            'puan' => $this->query->orderByDesc('rating_average')->orderByDesc('reviews_count'),
            default => $this->query->orderByDesc('is_featured')->orderBy('position')->latest('published_at'),
        };

        return $this;
    }

    public function featured(): self
    {
        $this->query->where('is_featured', true);

        return $this;
    }

    /** @return LengthAwarePaginator<int, Product> */
    public function paginate(?int $perPage = null): LengthAwarePaginator
    {
        return $this->query->paginate($perPage ?? resolve(CatalogSettings::class)->products_per_page)->withQueryString();
    }

    /** Şu an indirimdeki ürünler (en az bir varyantta geçerli indirimli fiyat). */
    public function onSale(): self
    {
        $now = now();
        $this->query->whereHas('variants', fn (Builder $v) => $v->where('is_active', true)->whereNotNull('sale_price')
            ->where(fn (Builder $q) => $q->whereNull('sale_starts_at')->orWhere('sale_starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('sale_ends_at')->orWhere('sale_ends_at', '>', $now)));

        return $this;
    }

    /**
     * "Ürün ızgarası" bloğu (Faz 21.6): kaynak featured | new | sale | category.
     *
     * @return list<ProductCard>
     */
    public static function block(string $source, ?int $categoryId, int $limit): array
    {
        $query = new self;
        match ($source) {
            'new' => $query->sort('yeni'),
            'sale' => $query->onSale()->sort('onerilen'),
            'category' => ($category = $categoryId !== null ? Category::query()->find($categoryId) : null) instanceof Category ? $query->inCategory($category)->sort('onerilen') : $query->featured()->sort('onerilen'),
            default => $query->featured()->sort('onerilen'),
        };

        return array_values($query->take(max(1, min(24, $limit)))->map(fn (Product $p): ProductCard => ProductCard::fromProduct($p))->all());
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Product> */
    public function take(int $limit): \Illuminate\Database\Eloquent\Collection
    {
        return $this->query->limit($limit)->get();
    }

    /**
     * Kategori sayfasındaki filtre seçenekleri: kategorinin filtre özellikleri (yoksa tüm filtrelenebilirler).
     *
     * @return Collection<int, Attribute>
     */
    public static function facets(?Category $category = null): Collection
    {
        $attributes = $category?->filterAttributes()->with('values')->get();

        if ($attributes === null || $attributes->isEmpty()) {
            $attributes = Attribute::query()->where('is_filterable', true)
                ->whereIn('type', ['select', 'multiselect'])->orderBy('position')->with('values')->get();
        }

        return $attributes->values();
    }
}
