<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Pricing;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Models\VariantPriceHistory;
use App\Domain\Shared\Tax\VatCalculator;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;

/**
 * Fiyat Etiketi Yönetmeliği: indirimli satışta, indirim başlangıcından önceki son 30 gün içinde uygulanan
 * EN DÜŞÜK fiyat (KDV dahil). Kaynak: fiyat geçmişi (her fiyat değişikliğinde kaydedilir).
 * Uygulama ayrıntıları hukukçu teyidine bağlıdır (ACIK-KARARLAR).
 */
final class LowestRecentPrice
{
    public const int DAYS = 30;

    /** İndirimde değilse null. Geçmiş yoksa liste fiyatı. */
    public static function for(ProductVariant $variant): ?Money
    {
        $pricing = $variant->pricing();
        if (! $pricing->isOnSale()) {
            return null;
        }

        $start = self::saleStart($variant);
        $windowStart = $start->copy()->subDays(self::DAYS);

        // Pencere başında geçerli olan kayıt + pencere içindeki kayıtlar (indirim başlangıcından önce).
        $before = VariantPriceHistory::query()->where('product_variant_id', $variant->id)
            ->where('effective_from', '<=', $windowStart)->latest('effective_from')->latest('id')->value('effective_price');
        $within = VariantPriceHistory::query()->where('product_variant_id', $variant->id)
            ->where('effective_from', '>', $windowStart)->where('effective_from', '<', $start)->pluck('effective_price');

        $amounts = array_values(array_filter([...($before !== null ? [$before] : []), ...$within->all()], fn ($v): bool => $v !== null));
        $lowest = $amounts === [] ? $pricing->list()->amount : min(array_map(fn ($m): int => $m instanceof Money ? $m->amount : (int) $m, $amounts));

        $net = Money::of($lowest, store()->currency());

        return store()->pricesIncludeVat() ? $net : VatCalculator::grossFromNet($net, $variant->product->vat_rate);
    }

    /** İndirimin başladığı an: planlı başlangıç ya da indirimli fiyatın girildiği son kayıt. */
    private static function saleStart(ProductVariant $variant): Carbon
    {
        if ($variant->sale_starts_at !== null) {
            return Date::parse($variant->sale_starts_at);
        }

        $rows = VariantPriceHistory::query()->where('product_variant_id', $variant->id)->latest('effective_from')->latest('id')->get(['sale_price', 'effective_from']);
        $start = null;
        foreach ($rows as $row) {
            if ($row->sale_price === null) {
                break;
            }
            $start = $row->effective_from;
        }

        return $start !== null ? Date::parse($start) : now();
    }
}
