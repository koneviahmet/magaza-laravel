<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\ReviewStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;

/**
 * Listeleme/sıralama için türetilmiş alanlar: min/max fiyat, stokta mı, arama metni, puan.
 */
final class RefreshProductAggregatesAction
{
    public function handle(Product $product): void
    {
        $product->loadMissing('brand');
        $variants = $product->variants()->where('is_active', true)->get();
        $variants->each->setRelation('product', $product);
        $prices = $variants->map(fn (ProductVariant $v): int => $v->pricing()->effective()->amount);

        $reviews = $product->reviews()->where('status', ReviewStatus::Approved);
        $count = (clone $reviews)->count();
        $avg = $count > 0 ? (int) round(((float) (clone $reviews)->avg('rating')) * 100) : null;

        $product->forceFill([
            'min_price' => $prices->isEmpty() ? null : (int) $prices->min(),
            'max_price' => $prices->isEmpty() ? null : (int) $prices->max(),
            'in_stock' => $variants->contains(fn (ProductVariant $v): bool => $v->isInStock()),
            'reviews_count' => $count,
            'rating_average' => $avg,
            'search_text' => $this->searchText($product, array_values($variants->all())),
        ])->saveQuietly();
    }

    /** @param list<ProductVariant> $variants */
    private function searchText(Product $product, array $variants): string
    {
        $parts = array_values($product->getTranslations('name'));
        $parts[] = $product->brand?->name;

        foreach ($variants as $variant) {
            $parts[] = $variant->sku;
            $parts[] = $variant->barcode;
        }

        foreach ($product->attributeValues()->with('attributeValue')->get() as $pav) {
            if ($pav->attributeValue) {
                $parts = [...$parts, ...array_values((array) $pav->attributeValue->getTranslations('value'))];
            }
        }

        return mb_strtolower(implode(' ', array_filter($parts)), 'UTF-8');
    }
}
