<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

use App\Domain\Promotion\Engine\Rule;
use App\Domain\Promotion\Enums\PromotionType;
use App\Domain\Promotion\Models\Coupon;
use App\Domain\Promotion\Models\Promotion;
use App\Domain\Promotion\Support\CouponCode;

/**
 * Veritabanından motor kurallarını toplar: çalışan otomatik kampanyalar + sepetteki kupon.
 * Kupon geçersizse (yok, pasif, süresi dolmuş, başkasına özel, limit dolmuş) tek tip "geçersiz" döner — ayrıntı sızmaz.
 */
final class PromotionResolver
{
    /** @return array{rules: list<Rule>, coupon_valid: bool|null} coupon_valid null = kupon yok */
    public function rules(?string $couponCode, ?int $customerId): array
    {
        $rules = array_values(Promotion::query()->running()->where('type', PromotionType::Automatic)->get()
            ->map(fn (Promotion $p): Rule => $p->toRule())->all());

        if ($couponCode === null || $couponCode === '') {
            return ['rules' => $rules, 'coupon_valid' => null];
        }

        $coupon = $this->findUsable($couponCode, $customerId);
        if (! $coupon instanceof Coupon) {
            return ['rules' => $rules, 'coupon_valid' => false];
        }

        $rules[] = $coupon->promotion->toRule($coupon->code);

        return ['rules' => $rules, 'coupon_valid' => true];
    }

    public function findUsable(string $code, ?int $customerId): ?Coupon
    {
        $coupon = Coupon::query()->with('promotion')->where('code', CouponCode::normalize($code))->first();

        if (! $coupon instanceof Coupon || ! $coupon->promotion instanceof Promotion
            || $coupon->promotion->type !== PromotionType::Coupon || ! $coupon->promotion->isRunning() || ! $coupon->isUsableBy($customerId)) {
            return null;
        }

        $perCustomer = $coupon->promotion->usage_limit_per_customer;
        if ($perCustomer !== null && $customerId !== null
            && $coupon->promotion->redemptions()->where('customer_id', $customerId)->where('status', 'active')->count() >= $perCustomer) {
            return null;
        }

        return $coupon;
    }
}
