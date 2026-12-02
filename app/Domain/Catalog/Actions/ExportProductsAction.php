<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\AttributeType;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAttributeValue;
use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Ürünleri içe aktarmayla AYNI kolonlarla CSV'ye yazar (gidiş-dönüş: dışa aktar → düzenle → store:import-products).
 *
 * - Tek varyantlı ürün: bir satır, tüm kolonlar.
 * - Varyantlı ürün: varyant başına bir satır; içe aktarma bu satırlarda yalnızca fiyat ve stoğu okur.
 * - Excel formül enjeksiyonuna karşı metin hücreleri =, +, -, @ ile başlıyorsa başına ' eklenir (içe aktarma geri alır).
 */
final class ExportProductsAction
{
    private const int CHUNK = 200;

    /**
     * @param  resource  $handle  Yazılabilir akış
     * @return int Yazılan satır sayısı (başlık hariç)
     */
    public function handle($handle, ?ProductStatus $status = null): int
    {
        $attributes = Attribute::query()->where('is_variant_option', false)->orderBy('position')->orderBy('id')->get();
        $header = [...ImportProductsAction::COLUMNS, ...$attributes->map(fn (Attribute $a): string => 'attr:'.$a->code)->all()];

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $header, ';', '"', '');

        $rows = 0;
        $locale = store()->defaultLocale();

        Product::query()
            ->when($status instanceof ProductStatus, fn (Builder $q) => $q->where('status', $status))
            ->with(['brand', 'primaryCategory', 'categories', 'variants.optionValues', 'attributeValues.attributeValue', 'attributeValues.attribute'])
            ->orderBy('id')
            ->chunk(self::CHUNK, function ($products) use ($handle, $header, $attributes, $locale, &$rows): void {
                /** @var Product $product */
                foreach ($products as $product) {
                    foreach ($this->rowsFor($product, array_values($attributes->all()), $locale) as $row) {
                        fputcsv($handle, array_map(fn (string $col): string => $row[$col] ?? '', $header), ';', '"', '');
                        $rows++;
                    }
                }
            });

        return $rows;
    }

    /**
     * @param  list<Attribute>  $attributes
     * @return list<array<string, string>>
     */
    private function rowsFor(Product $product, array $attributes, string $locale): array
    {
        $name = (string) $product->getTranslation('name', $locale, false);

        if ($product->has_variants) {
            return array_values($product->variants->sortBy('id')->map(fn (ProductVariant $v): array => [
                'sku' => $v->sku,
                'name' => self::safe($name.' — '.$v->optionLabel()),
                'price' => $v->price->toDecimal(),
                'sale_price' => $v->sale_price?->toDecimal() ?? '',
                'stock' => (string) $v->stock_quantity,
            ])->all());
        }

        $variant = $product->variants->firstWhere('is_default', true) ?? $product->variants->first();
        if (! $variant instanceof ProductVariant) {
            return [];
        }

        $extra = $product->categories->pluck('slug')->reject(fn (string $slug): bool => $slug === $product->primaryCategory?->slug)->values()->all();

        $row = [
            'sku' => $variant->sku,
            'name' => self::safe($name),
            'category' => $product->primaryCategory->slug ?? ($product->categories->first()->slug ?? ''),
            'extra_categories' => implode('|', $product->primaryCategory !== null ? $extra : array_slice($extra, 1)),
            'brand' => self::safe((string) $product->brand?->name),
            'price' => $variant->price->toDecimal(),
            'sale_price' => $variant->sale_price?->toDecimal() ?? '',
            'stock' => (string) $variant->stock_quantity,
            'vat_rate' => (string) $product->vat_rate,
            'weight_grams' => $variant->weight_grams !== null ? (string) $variant->weight_grams : '',
            'barcode' => self::safe((string) $variant->barcode),
            'short_description' => self::safe((string) $product->getTranslation('short_description', $locale, false)),
            'description' => self::safe((string) $product->getTranslation('description', $locale, false)),
            'meta_title' => self::safe((string) $product->getTranslation('meta_title', $locale, false)),
            'meta_description' => self::safe((string) $product->getTranslation('meta_description', $locale, false)),
            'is_featured' => $product->is_featured ? 'evet' : '',
            'publish' => $product->status === ProductStatus::Published ? 'evet' : '',
        ];

        $values = $product->attributeValues->groupBy('attribute_id');
        foreach ($attributes as $attribute) {
            /** @var Collection<int, ProductAttributeValue> $pavs */
            $pavs = $values->get($attribute->id, collect());
            if ($pavs->isEmpty()) {
                continue;
            }

            $row['attr:'.$attribute->code] = self::safe(match ($attribute->type) {
                AttributeType::Select, AttributeType::Multiselect => $pavs->map(fn (ProductAttributeValue $p): string => (string) $p->attributeValue?->getTranslation('value', $locale))->filter()->implode('|'),
                AttributeType::Boolean => $pavs->first()->value_boolean ? 'evet' : 'hayır',
                AttributeType::Number => rtrim(rtrim((string) $pavs->first()->value_number, '0'), '.'),
                AttributeType::Text => (string) $pavs->first()->getTranslation('value_text', $locale),
            });
        }

        return [$row];
    }

    /** Excel/LibreOffice formül enjeksiyonu (CSV injection) koruması. */
    public static function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
