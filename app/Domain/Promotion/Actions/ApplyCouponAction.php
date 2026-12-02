<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Actions;

use App\Domain\Cart\Models\Cart;
use App\Domain\Promotion\PromotionResolver;
use App\Domain\Promotion\Support\CouponCode;

/**
 * Sepete kupon ekler. Geçersiz kodda tek tip mesaj (var olmayan / pasif / başkasına özel aynı görünür).
 * Geçerli ama koşulu sağlanmayan kupon sepette kalır; sepet özeti nedenini gösterir (ör. "500 ₺ ve üzeri").
 */
final class ApplyCouponAction
{
    /** @return bool kupon geçerli mi */
    public function handle(Cart $cart, string $code): bool
    {
        $code = CouponCode::normalize($code);

        if ($code === '' || resolve(PromotionResolver::class)->findUsable($code, $cart->customer_id) === null) {
            return false;
        }

        $cart->forceFill(['coupon_code' => $code])->save();

        return true;
    }

    public function remove(Cart $cart): void
    {
        $cart->forceFill(['coupon_code' => null])->save();
    }
}
