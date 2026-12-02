<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\AttributeType;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Ürün düzeyindeki özellik değerlerini yazar. Değer tipi özelliğin türüne göre doğrulanır.
 */
final class SyncProductAttributesAction
{
    /** @param array<int|string, mixed> $values attribute_id => değer (select: id, multiselect: id[], number, text, bool) */
    public function handle(Product $product, array $values): void
    {
        $attributes = Attribute::query()->whereKey(array_keys($values))->get()->keyBy('id');

        DB::transaction(function () use ($product, $values, $attributes): void {
            foreach ($values as $attributeId => $value) {
                $attribute = $attributes->get((int) $attributeId);

                if ($attribute === null) {
                    continue;
                }

                $product->attributeValues()->where('attribute_id', $attribute->id)->delete();

                if (in_array($value, [null, '', []], true)) {
                    continue;
                }

                match ($attribute->type) {
                    AttributeType::Select, AttributeType::Multiselect => $this->syncChoices($product, $attribute, array_values((array) $value)),
                    AttributeType::Number => $product->attributeValues()->create(['attribute_id' => $attribute->id, 'value_number' => (string) (float) str_replace(',', '.', (string) $value)]),
                    AttributeType::Text => $product->attributeValues()->create(['attribute_id' => $attribute->id, 'value_text' => mb_substr(strip_tags((string) $value), 0, 255)]),
                    AttributeType::Boolean => $product->attributeValues()->create(['attribute_id' => $attribute->id, 'value_boolean' => (bool) $value]),
                };
            }
        });

        resolve(RefreshProductAggregatesAction::class)->handle($product);
    }

    /** @param list<int|string> $ids */
    private function syncChoices(Product $product, Attribute $attribute, array $ids): void
    {
        $valid = AttributeValue::query()->where('attribute_id', $attribute->id)->whereKey($ids)->pluck('id');

        if ($attribute->type === AttributeType::Select) {
            $valid = $valid->take(1);
        }

        foreach ($valid as $id) {
            $product->attributeValues()->create(['attribute_id' => $attribute->id, 'attribute_value_id' => $id]);
        }
    }

    /** @return array<int, mixed> Form doldurmak için attribute_id => değer */
    public static function formState(Product $product): array
    {
        $state = [];

        foreach ($product->attributeValues()->with('attribute')->get() as $pav) {
            $type = $pav->attribute->type;
            $state[$pav->attribute_id] = match ($type) {
                AttributeType::Multiselect => [...($state[$pav->attribute_id] ?? []), $pav->attribute_value_id],
                AttributeType::Select => $pav->attribute_value_id,
                AttributeType::Number => $pav->value_number !== null ? rtrim(rtrim((string) $pav->value_number, '0'), '.') : null,
                AttributeType::Text => $pav->getTranslation('value_text', app()->getLocale()),
                AttributeType::Boolean => $pav->value_boolean,
            };
        }

        return $state;
    }
}
