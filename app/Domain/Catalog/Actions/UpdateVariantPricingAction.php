<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Events\ProductPriceChanged;
use App\Domain\Catalog\Exceptions\CatalogRuleViolation;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Models\VariantPriceHistory;
use App\Domain\Shared\ValueObjects\Money;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Fiyat değişikliğinin tek yolu: fiyat geçmişine yazar (Faz 13 "son 30 gün en düşük fiyat").
 */
final class UpdateVariantPricingAction
{
    public function handle(
        ProductVariant $variant,
        Money $price,
        ?Money $salePrice = null,
        ?CarbonInterface $saleStartsAt = null,
        ?CarbonInterface $saleEndsAt = null,
        ?User $user = null,
    ): ProductVariant {
        if ($salePrice instanceof Money && ! $salePrice->lessThan($price)) {
            throw CatalogRuleViolation::invalidSalePrice();
        }

        if ($saleStartsAt instanceof CarbonInterface && $saleEndsAt instanceof CarbonInterface && $saleEndsAt->lte($saleStartsAt)) {
            throw new CatalogRuleViolation('İndirim bitişi başlangıçtan sonra olmalı.');
        }

        $variant->loadMissing('product');

        return DB::transaction(function () use ($variant, $price, $salePrice, $saleStartsAt, $saleEndsAt, $user): ProductVariant {
            $variant->fill([
                'price' => $price,
                'sale_price' => $salePrice,
                'sale_starts_at' => $salePrice instanceof Money ? $saleStartsAt : null,
                'sale_ends_at' => $salePrice instanceof Money ? $saleEndsAt : null,
            ]);

            $dirty = $variant->isDirty(['price', 'sale_price', 'sale_starts_at', 'sale_ends_at']) || ! $variant->exists;
            $variant->save();

            if ($dirty) {
                self::recordHistory($variant, $user);
                DB::afterCommit(fn () => event(new ProductPriceChanged($variant->product)));
            }

            resolve(RefreshProductAggregatesAction::class)->handle($variant->product);

            return $variant;
        });
    }

    public static function recordHistory(ProductVariant $variant, ?User $user = null): void
    {
        $variant->loadMissing('product');
        VariantPriceHistory::query()->create([
            'product_variant_id' => $variant->id,
            'price' => $variant->price,
            'sale_price' => $variant->sale_price,
            'effective_price' => $variant->pricing()->effective(),
            'effective_from' => now(),
            'user_id' => $user?->getKey(),
        ]);
    }
}
