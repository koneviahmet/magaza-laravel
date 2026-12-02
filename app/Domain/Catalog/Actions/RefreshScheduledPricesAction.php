<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Events\ProductPriceChanged;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Zamanlanmış indirimin başladığı/bittiği anı yakalar (catalog:refresh-scheduled, 5 dk).
 * Etkin fiyat değişen varyantlar için: fiyat geçmişi kaydı ("son 30 gün en düşük fiyat" bu kayıttan okunur),
 * ürünün liste fiyatı (min/max — sıralama ve fiyat filtresi) ve ProductPriceChanged.
 */
final class RefreshScheduledPricesAction
{
    public const string LAST_RUN = 'catalog:scheduled-prices:last-run';

    /** @return int Etkilenen varyant sayısı */
    public function handle(?CarbonInterface $now = null): int
    {
        $now ??= now();
        $last = Cache::get(self::LAST_RUN);
        $since = is_string($last) ? now()->parse($last) : $now->copy()->subMinutes(10);

        if ($since->gte($now)) {
            return 0;
        }

        $crossed = fn (Builder $q, string $column) => $q->where($column, '>', $since)->where($column, '<=', $now);

        $variants = ProductVariant::query()
            ->whereNotNull('sale_price')
            ->where(fn (Builder $q) => $q->where(fn (Builder $w) => $crossed($w, 'sale_starts_at'))->orWhere(fn (Builder $w) => $crossed($w, 'sale_ends_at')))
            ->with('product')
            ->get();

        $products = [];
        foreach ($variants as $variant) {
            DB::transaction(fn () => UpdateVariantPricingAction::recordHistory($variant));
            $products[$variant->product_id] = $variant->product;
        }

        foreach ($products as $product) {
            if ($product instanceof Product) {
                resolve(RefreshProductAggregatesAction::class)->handle($product);
                event(new ProductPriceChanged($product));
            }
        }

        Cache::forever(self::LAST_RUN, $now->toIso8601String());

        return $variants->count();
    }
}
