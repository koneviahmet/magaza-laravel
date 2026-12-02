<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Exceptions\CatalogRuleViolation;
use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

final class DeleteVariantAction
{
    public function handle(ProductVariant $variant): void
    {
        $variant->loadMissing('product');

        DB::transaction(function () use ($variant): void {
            $others = ProductVariant::query()->where('product_id', $variant->product_id)
                ->where('is_active', true)->whereKeyNot($variant->id)->lockForUpdate()->count();

            if ($others === 0) {
                throw CatalogRuleViolation::cannotDeleteLastVariant();
            }

            $wasDefault = $variant->is_default;
            $variant->forceFill(['is_default' => false])->save();
            $variant->delete(); // soft delete: stok hareketleri ve siparişler için iz korunur

            if ($wasDefault) {
                ProductVariant::query()->where('product_id', $variant->product_id)->where('is_active', true)->orderBy('position')->first()?->update(['is_default' => true]);
            }

            resolve(RefreshProductAggregatesAction::class)->handle($variant->product);
        });
    }
}
