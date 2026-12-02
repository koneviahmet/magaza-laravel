<?php

declare(strict_types=1);

namespace App\View\Data;

use App\Domain\Catalog\Enums\AttributeType;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAttributeValue;
use App\Domain\Catalog\Models\ProductReview;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Pricing\LowestRecentPrice;
use App\Domain\Catalog\Queries\CategoryTree;
use App\Settings\CommerceSettings;

/**
 * Ürün detay sayfası verisi: galeri, varyant seçici (JSON), özellik tablosu, yorumlar.
 */
final readonly class ProductPage
{
    /**
     * @param  list<Image>  $images
     * @param  list<array{id: int, name: string, values: list<array{id: int, name: string, swatch: ?string}>}>  $axes
     * @param  list<array<string, mixed>>  $variants
     * @param  list<array{name: string, value: string}>  $specs
     * @param  list<array{name: string, url: string}>  $breadcrumb
     * @param  list<array{author: string, rating: int, title: ?string, body: string, reply: ?string, date: string, verified: bool}>  $reviews
     */
    public function __construct(
        public ProductCard $card,
        public string $slug,
        public ?string $shortDescription,
        public ?string $descriptionHtml,
        public ?string $brand,
        public array $images,
        public array $axes,
        public array $variants,
        public int $defaultVariantId,
        public array $specs,
        public array $breadcrumb,
        public array $reviews,
        public ?string $videoUrl,
        public int $vatRate,
        public bool $pricesIncludeVat,
        public int $productId = 0,
    ) {}

    public static function fromProduct(Product $product): self
    {
        $product->loadMissing(['media', 'badges', 'brand', 'primaryCategory', 'defaultVariant', 'optionAttributes.values', 'attributeValues.attribute', 'attributeValues.attributeValue']);
        $locale = app()->getLocale();
        $name = (string) $product->getTranslation('name', $locale);

        $variants = $product->variants()->where('is_active', true)->with('optionValues')->get();
        $variants->each->setRelation('product', $product);

        $usedValueIds = $variants->flatMap(fn (ProductVariant $v) => $v->optionValues->pluck('id'))->unique();

        $axes = $product->has_variants ? $product->optionAttributes->map(fn (Attribute $a): array => [
            'id' => $a->id,
            'name' => (string) $a->getTranslation('name', $locale),
            'values' => array_values($a->values->filter(fn (AttributeValue $v): bool => $usedValueIds->contains($v->id))
                ->map(fn (AttributeValue $v): array => ['id' => $v->id, 'name' => (string) $v->getTranslation('value', $locale), 'swatch' => $v->swatch])
                ->all()),
        ])->values()->all() : [];

        $showLowest = resolve(CommerceSettings::class)->show_lowest_price_30_days;
        $variantData = $variants->map(function (ProductVariant $v) use ($showLowest): array {
            $p = $v->pricing();

            return [
                'id' => $v->id,
                'sku' => $v->sku,
                'options' => $v->optionValues->mapWithKeys(fn (AttributeValue $o): array => [(string) $o->attribute_id => $o->id])->all(),
                'price' => $p->effective()->format(),
                'listPrice' => $p->isOnSale() ? $p->list()->format() : null,
                'lowest30' => $showLowest && $p->isOnSale() ? LowestRecentPrice::for($v)?->format() : null,
                'discount' => $p->discountPercent(),
                'inStock' => $v->isInStock(),
                'backorder' => $v->track_stock && $v->stock_quantity <= 0 && $v->allow_backorder,
                'backorderDate' => $v->backorder_available_at?->translatedFormat('j F Y'),
                'lowStock' => $v->track_stock && $v->stock_quantity > 0 && $v->stock_quantity <= $v->lowStockThreshold() ? $v->stock_quantity : null,
            ];
        })->values()->all();

        $specs = $product->attributeValues
            ->filter(fn (ProductAttributeValue $pav): bool => $pav->attribute->is_visible_on_product)
            ->groupBy('attribute_id')
            ->map(function ($rows) use ($locale): array {
                /** @var ProductAttributeValue $first */
                $first = $rows->first();
                $attribute = $first->attribute;
                $value = match ($attribute->type) {
                    AttributeType::Select, AttributeType::Multiselect => $rows->map(fn (ProductAttributeValue $r): string => (string) $r->attributeValue?->getTranslation('value', $locale))->implode(', '),
                    AttributeType::Number => rtrim(rtrim((string) $first->value_number, '0'), '.').($attribute->unit ? ' '.$attribute->unit : ''),
                    AttributeType::Text => (string) $first->getTranslation('value_text', $locale),
                    AttributeType::Boolean => $first->value_boolean ? __s('Evet') : __s('Hayır'),
                };

                return ['name' => (string) $attribute->getTranslation('name', $locale), 'value' => $value, 'position' => $attribute->position];
            })
            ->sortBy('position')->map(fn (array $s): array => ['name' => $s['name'], 'value' => $s['value']])->values()->all();

        $images = $product->getMedia('gallery')->map(fn ($m): ?Image => Image::fromMedia($m, $name))->filter()->values()->all();

        $reviews = $product->reviews()->approved()->latest()->limit(20)->get()->map(fn (ProductReview $r): array => [
            'author' => $r->author_name,
            'rating' => $r->rating,
            'title' => $r->title,
            'body' => $r->body,
            'reply' => $r->reply,
            'date' => $r->created_at?->translatedFormat('j F Y') ?? '',
            'verified' => $r->is_verified_purchase,
        ])->all();

        $default = $variants->firstWhere('is_default', true) ?? $variants->first();

        return new self(
            card: ProductCard::fromProduct($product),
            slug: $product->slug,
            shortDescription: $product->getTranslation('short_description', $locale) ?: null,
            descriptionHtml: $product->getTranslation('description', $locale) ?: null,
            brand: $product->brand?->name,
            images: array_values($images),
            axes: array_values($axes),
            variants: array_values($variantData),
            defaultVariantId: (int) $default?->id,
            specs: array_values($specs),
            breadcrumb: $product->primaryCategory ? CategoryTree::breadcrumb($product->primaryCategory) : [],
            reviews: array_values($reviews),
            videoUrl: $product->video_url,
            vatRate: $product->vat_rate,
            pricesIncludeVat: store()->pricesIncludeVat(),
            productId: $product->id,
        );
    }
}
