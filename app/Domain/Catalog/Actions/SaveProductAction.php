<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\StockMovementType;
use App\Domain\Catalog\Exceptions\CatalogRuleViolation;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Support\SlugGenerator;
use App\Domain\Shared\ValueObjects\Money;
use App\Models\User;
use App\Settings\CommerceSettings;
use App\Support\Html\HtmlSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ürün oluşturma/güncelleme. Varyantsız üründe tek bir "varsayılan varyant" vardır
 * (fiyat, stok ve SKU her zaman varyantta durur).
 */
final class SaveProductAction
{
    /**
     * @param  array<string, mixed>  $data  Ürün alanları + categories (id listesi) + isteğe bağlı default_variant
     *                                      [sku, price (Money), sale_price, stock, track_stock, allow_backorder, weight_grams]
     */
    public function handle(array $data, ?Product $product = null, ?User $user = null): Product
    {
        $vat = (int) ($data['vat_rate'] ?? resolve(CommerceSettings::class)->default_vat_rate);

        if (! in_array($vat, array_map(intval(...), resolve(CommerceSettings::class)->vat_rates), true)) {
            throw CatalogRuleViolation::invalidVatRate($vat);
        }

        if (filled($data['video_url'] ?? null) && ! $this->allowedVideo((string) $data['video_url'])) {
            throw new CatalogRuleViolation('Video yalnızca YouTube veya Vimeo (https) bağlantısı olabilir.');
        }

        return DB::transaction(function () use ($data, $product, $user, $vat): Product {
            $product ??= new Product;
            $name = $data['name'] ?? $product->getTranslation('name', store()->defaultLocale(), false);

            $attributes = [
                'name' => $name,
                'slug' => SlugGenerator::unique(filled($data['slug'] ?? null) ? (string) $data['slug'] : (string) $name, Product::class, $product->id),
                'short_description' => $data['short_description'] ?? null,
                'description' => HtmlSanitizer::clean($data['description'] ?? null),
                'meta_title' => $data['meta_title'] ?? null,
                'meta_description' => $data['meta_description'] ?? null,
                'brand_id' => $data['brand_id'] ?? null,
                'primary_category_id' => $data['primary_category_id'] ?? null,
                'vat_rate' => $vat,
                'is_featured' => (bool) ($data['is_featured'] ?? false),
                'video_url' => $data['video_url'] ?? null,
                'status' => $data['status'] ?? ($product->status ?? ProductStatus::Draft),
                'published_at' => $data['published_at'] ?? $product->published_at,
            ];

            $product->fill($attributes)->save();

            $categories = array_map(intval(...), (array) ($data['categories'] ?? []));
            if ($product->primary_category_id !== null && ! in_array($product->primary_category_id, $categories, true)) {
                $categories[] = $product->primary_category_id; // ana kategori her zaman pivotta
            }
            $product->categories()->sync($categories);

            if (! $product->has_variants && isset($data['default_variant'])) {
                $this->saveDefaultVariant($product, (array) $data['default_variant'], $user);
            }

            resolve(RefreshProductAggregatesAction::class)->handle($product->refresh());

            return $product;
        });
    }

    /** @param array<string, mixed> $v */
    private function saveDefaultVariant(Product $product, array $v, ?User $user): void
    {
        $variant = $product->defaultVariant()->first();
        $isNew = $variant === null;

        $variant ??= new ProductVariant([
            'product_id' => $product->id,
            'option_signature' => 'default',
            'is_default' => true,
        ]);

        $variant->fill([
            'sku' => filled($v['sku'] ?? null) ? Str::upper((string) $v['sku']) : ($variant->sku ?? self::generateSku($product)),
            'barcode' => $v['barcode'] ?? $variant->barcode,
            'track_stock' => (bool) ($v['track_stock'] ?? true),
            'allow_backorder' => (bool) ($v['allow_backorder'] ?? false),
            'backorder_available_at' => $v['backorder_available_at'] ?? null,
            'weight_grams' => $v['weight_grams'] ?? null,
            'low_stock_threshold' => $v['low_stock_threshold'] ?? null,
            'cost_price' => $v['cost_price'] ?? $variant->cost_price,
        ]);

        if ($isNew) {
            $variant->price = $v['price'] ?? Money::zero(store()->currency());
            $variant->sale_price = $v['sale_price'] ?? null;
            $variant->sale_starts_at = $v['sale_starts_at'] ?? null;
            $variant->sale_ends_at = $v['sale_ends_at'] ?? null;
            $variant->save();
            UpdateVariantPricingAction::recordHistory($variant, $user);

            $initial = (int) ($v['stock'] ?? 0);
            if ($initial !== 0) {
                resolve(RecordStockMovementAction::class)->handle($variant, $initial, StockMovementType::Initial, 'Ürün oluşturuldu', $user);
            }

            return;
        }

        $variant->save();

        if (isset($v['price'])) {
            resolve(UpdateVariantPricingAction::class)->handle($variant, $v['price'], $v['sale_price'] ?? null, $v['sale_starts_at'] ?? null, $v['sale_ends_at'] ?? null, $user);
        }
    }

    public static function generateSku(Product $product): string
    {
        $base = Str::upper(Str::limit(str_replace('-', '', SlugGenerator::slugify((string) $product->getTranslation('name', store()->defaultLocale()))), 8, ''));

        return store()->orderPrefix().'-'.($base ?: 'URUN').'-'.$product->id;
    }

    private function allowedVideo(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return str_starts_with($url, 'https://')
            && in_array($host, ['www.youtube.com', 'youtube.com', 'youtu.be', 'vimeo.com', 'player.vimeo.com'], true);
    }
}
