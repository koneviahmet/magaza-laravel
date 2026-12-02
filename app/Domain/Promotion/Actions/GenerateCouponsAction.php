<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Actions;

use App\Domain\Promotion\Models\Coupon;
use App\Domain\Promotion\Models\Promotion;
use App\Domain\Promotion\Support\CouponCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Kupon üretimi. Toplu kodlar kriptografik rastgele, en az 8 karakter, karışabilen karakter yok (~40+ bit).
 */
final class GenerateCouponsAction
{
    public function single(Promotion $promotion, string $code, ?int $usageLimit = null, ?int $customerId = null): Coupon
    {
        $coupon = new Coupon(['code' => CouponCode::normalize($code), 'usage_limit' => $usageLimit, 'customer_id' => $customerId]);
        $promotion->coupons()->save($coupon);

        return $coupon;
    }

    /** @return string toplu üretim kimliği */
    public function batch(Promotion $promotion, int $quantity, string $prefix = '', int $length = 10, int $usageLimit = 1): string
    {
        $quantity = max(1, min(10000, $quantity));
        $length = max(8, min(16, $length));
        $batch = now()->format('YmdHis').'-'.Str::lower(Str::random(6));

        DB::transaction(function () use ($promotion, $quantity, $prefix, $length, $usageLimit, $batch): void {
            $made = 0;
            while ($made < $quantity) {
                $codes = [];
                for ($i = 0; $i < min(500, $quantity - $made); $i++) {
                    $codes[CouponCode::random($length, $prefix)] = true;
                }
                $existing = Coupon::query()->whereIn('code', array_keys($codes))->pluck('code')->all();
                $fresh = array_diff(array_keys($codes), $existing);

                Coupon::query()->insert(array_map(fn (string $code): array => [
                    'promotion_id' => $promotion->id, 'code' => $code, 'batch' => $batch, 'usage_limit' => $usageLimit,
                    'usage_count' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ], array_values($fresh)));
                $made += count($fresh);
            }
        });

        activity('promotions')->performedOn($promotion)->withProperties(['batch' => $batch, 'quantity' => $quantity])->log('Toplu kupon üretildi');

        return $batch;
    }
}
