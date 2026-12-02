<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Events\ProductPublished;
use App\Domain\Catalog\Exceptions\CatalogRuleViolation;
use App\Domain\Catalog\Models\Product;
use Carbon\CarbonInterface;

/** Yayın kontrol listesi: ad, en az bir aktif varyant, fiyat > 0. */
final class PublishProductAction
{
    public function handle(Product $product, ?CarbonInterface $at = null): Product
    {
        if (blank($product->getTranslation('name', store()->defaultLocale(), false))) {
            throw CatalogRuleViolation::cannotPublish('ürün adı boş.');
        }

        $active = $product->variants()->where('is_active', true)->get();

        if ($active->isEmpty()) {
            throw CatalogRuleViolation::cannotPublish('aktif varyant yok.');
        }

        if ($active->contains(fn ($v): bool => $v->price->isZero())) {
            throw CatalogRuleViolation::cannotPublish('fiyatı 0 olan varyant var.');
        }

        $product->forceFill(['status' => ProductStatus::Published, 'published_at' => $at ?? $product->published_at ?? now()])->save();

        event(new ProductPublished($product));

        return $product;
    }

    public function unpublish(Product $product, ProductStatus $to = ProductStatus::Draft): Product
    {
        $product->forceFill(['status' => $to])->save();

        return $product;
    }
}
