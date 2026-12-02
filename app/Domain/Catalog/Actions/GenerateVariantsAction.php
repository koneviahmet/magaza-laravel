<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\StockMovementType;
use App\Domain\Catalog\Exceptions\CatalogRuleViolation;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Shared\ValueObjects\Money;
use App\Models\User;
use App\Settings\CatalogSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seçilen eksen değerlerinin kartezyen çarpımıyla varyant üretir.
 * Var olan kombinasyonları atlar; ürünü varyantlı moda geçirir.
 */
final class GenerateVariantsAction
{
    /**
     * @param  array<int, list<int>>  $axes  attribute_id => [attribute_value_id, ...]
     * @return int Oluşturulan varyant sayısı
     */
    public function handle(Product $product, array $axes, Money $price, int $initialStock = 0, ?User $user = null): int
    {
        $axes = array_filter($axes, fn (array $ids): bool => $ids !== []);
        ksort($axes);

        $attributes = Attribute::query()->whereKey(array_keys($axes))->get()->keyBy('id');

        foreach ($attributes as $attribute) {
            if (! $attribute->is_variant_option) {
                throw CatalogRuleViolation::attributeNotVariantOption($attribute->code);
            }
        }

        $combinations = [[]];
        foreach ($axes as $attributeId => $valueIds) {
            $values = AttributeValue::query()->where('attribute_id', $attributeId)->whereKey($valueIds)->orderBy('position')->get();
            $next = [];
            foreach ($combinations as $combo) {
                foreach ($values as $value) {
                    $next[] = [...$combo, $value];
                }
            }
            $combinations = $next;
        }

        $max = resolve(CatalogSettings::class)->max_variant_combinations;
        if (count($combinations) > $max) {
            throw CatalogRuleViolation::tooManyCombinations(count($combinations), $max);
        }

        return DB::transaction(function () use ($product, $axes, $combinations, $price, $initialStock, $user): int {
            $product->optionAttributes()->syncWithoutDetaching(
                collect(array_keys($axes))->mapWithKeys(fn (int $id, int $i): array => [$id => ['position' => $i]])->all()
            );

            // Varsayılan (eksensiz) varyant, ilk gerçek varyant oluşunca pasifleşir.
            $product->variants()->where('option_signature', 'default')->update(['is_active' => false, 'is_default' => false]);
            $product->forceFill(['has_variants' => true])->save();

            $created = 0;
            $position = (int) $product->variants()->max('position');
            $base = Str::upper(Str::limit(str_replace('-', '', $product->slug), 10, ''));

            foreach ($combinations as $combo) {
                $signature = collect($combo)->map(fn (AttributeValue $v): string => $v->attribute_id.':'.$v->id)->implode('|');

                if ($product->variants()->withTrashed()->where('option_signature', $signature)->exists()) {
                    continue;
                }

                $sku = $base.'-'.collect($combo)->map(fn (AttributeValue $v): string => Str::upper($v->slug))->implode('-');

                $variant = ProductVariant::query()->create([
                    'product_id' => $product->id,
                    'sku' => ProductVariant::query()->withTrashed()->where('sku', $sku)->exists() ? $sku.'-'.Str::upper(Str::random(3)) : $sku,
                    'option_signature' => $signature,
                    'price' => $price,
                    'is_default' => false,
                    'position' => ++$position,
                ]);

                foreach ($combo as $value) {
                    $variant->optionValues()->attach($value->id, ['attribute_id' => $value->attribute_id]);
                }

                UpdateVariantPricingAction::recordHistory($variant, $user);

                if ($initialStock > 0) {
                    resolve(RecordStockMovementAction::class)->handle($variant, $initialStock, StockMovementType::Initial, 'Varyant oluşturuldu', $user);
                }

                $created++;
            }

            // Ürün başına tam bir varsayılan varyant.
            if (! $product->variants()->where('is_default', true)->where('is_active', true)->exists()) {
                $product->variants()->where('is_active', true)->orderBy('position')->first()?->update(['is_default' => true]);
            }

            resolve(RefreshProductAggregatesAction::class)->handle($product);

            return $created;
        });
    }
}
