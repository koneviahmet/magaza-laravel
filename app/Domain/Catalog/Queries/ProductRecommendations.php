<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Queries;

use App\Domain\Catalog\Enums\ProductRelationType;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Collection;

/**
 * Ürün sayfası ve sepet önerileri. Yalnızca görünür ürünler; sıra panelde verilen sıradır.
 */
final class ProductRecommendations
{
    private const array WITH = ['media', 'badges', 'defaultVariant'];

    /** @return Collection<int, Product> İlgili ürünler; yoksa aynı ana kategoriden yedek */
    public function related(Product $product, int $limit = 8): Collection
    {
        $related = $product->relatedProducts(ProductRelationType::Related)->visible()->with(self::WITH)->limit($limit)->get();

        if ($related->isEmpty() && $product->primary_category_id !== null) {
            return Product::query()->visible()->whereKeyNot($product->id)
                ->whereHas('categories', fn ($q) => $q->where('categories.id', $product->primary_category_id))
                ->with(self::WITH)->limit(min($limit, 4))->get();
        }

        return $related;
    }

    /** @return Collection<int, Product> Üst satış (daha üst model) — yedek yok */
    public function upSell(Product $product, int $limit = 4): Collection
    {
        return $product->relatedProducts(ProductRelationType::UpSell)->visible()->with(self::WITH)->limit($limit)->get();
    }

    /**
     * Sepetteki ürünlerin çapraz satış önerileri: sepette olanlar hariç, stokta olanlar önce, tekrarsız.
     *
     * @param  list<int>  $variantIds
     * @return Collection<int, Product>
     */
    public function crossSellForVariants(array $variantIds, int $limit = 4): Collection
    {
        if ($variantIds === []) {
            return new Collection;
        }

        $inCart = ProductVariant::query()->withTrashed()->whereKey($variantIds)->pluck('product_id')->unique()->values()->all();

        return Product::query()->visible()
            ->whereKeyNot($inCart)
            ->whereIn('products.id', fn ($q) => $q->select('related_product_id')->from('product_relations')
                ->whereIn('product_id', $inCart)->where('type', ProductRelationType::CrossSell->value))
            ->orderByDesc('in_stock')->orderBy('products.id')
            ->with(self::WITH)->limit($limit)->get();
    }
}
