<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\ProductRelationType;
use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * İlgili / çapraz / üst satış listelerini yazar. Sıra = verilen sıra; ürün kendisiyle ilişkilendirilemez.
 */
final class SyncProductRelationsAction
{
    public const int MAX_PER_TYPE = 20;

    /** @param array<string, list<int|string>> $relations tür değeri => ürün id listesi */
    public function handle(Product $product, array $relations): void
    {
        DB::transaction(function () use ($product, $relations): void {
            foreach (ProductRelationType::cases() as $type) {
                if (! array_key_exists($type->value, $relations)) {
                    continue;
                }

                $ids = array_values(array_unique(array_map(intval(...), $relations[$type->value])));
                $ids = array_slice(array_values(array_filter($ids, fn (int $id): bool => $id > 0 && $id !== $product->id)), 0, self::MAX_PER_TYPE);
                $existing = Product::query()->whereKey($ids)->pluck('id')->all();

                $sync = [];
                foreach ($ids as $position => $id) {
                    if (in_array($id, $existing, true)) {
                        $sync[$id] = ['type' => $type->value, 'position' => $position];
                    }
                }

                DB::table('product_relations')->where('product_id', $product->id)->where('type', $type->value)->delete();
                foreach ($sync as $id => $pivot) {
                    DB::table('product_relations')->insert(['product_id' => $product->id, 'related_product_id' => $id, ...$pivot]);
                }
            }
        });
    }

    /** @return array<string, list<int>> Form doldurmak için */
    public static function formState(Product $product): array
    {
        $state = [];
        foreach (ProductRelationType::cases() as $type) {
            $state[$type->value] = array_values(DB::table('product_relations')->where('product_id', $product->id)->where('type', $type->value)
                ->orderBy('position')->pluck('related_product_id')->map(intval(...))->all());
        }

        return $state;
    }
}
