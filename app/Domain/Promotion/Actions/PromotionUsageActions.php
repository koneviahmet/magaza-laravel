<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Actions;

use App\Domain\Cart\Data\CartTotals;
use App\Domain\Checkout\Exceptions\CheckoutException;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Models\Order;
use App\Domain\Promotion\Models\Coupon;
use App\Domain\Promotion\Models\OrderAdjustment;
use App\Domain\Promotion\Models\Promotion;
use App\Domain\Promotion\Models\PromotionRedemption;
use Illuminate\Support\Facades\DB;

/**
 * Kampanya/kupon kullanımının yan etkili kısmı — yalnızca sipariş anında, sipariş transaction'ı içinde.
 * Limit kontrolü + sayaç artışı aynı kilit altında (aynı tek kullanımlık kupon iki siparişte kullanılamaz).
 */
final class PromotionUsageActions
{
    /** Sipariş transaction'ı İÇİNDE çağrılır. */
    public function reserve(Order $order, CartTotals $totals, string $email): void
    {
        if ($totals->adjustments === []) {
            return;
        }

        $emailHash = hash('sha256', mb_strtolower(trim($email)));
        $ids = array_values(array_unique(array_column($totals->adjustments, 'promotion_id')));
        $promotions = Promotion::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($totals->adjustments as $adj) {
            $promotion = $promotions[$adj['promotion_id']] ?? null;
            $coupon = $adj['code'] !== null ? Coupon::query()->where('code', $adj['code'])->lockForUpdate()->first() : null;

            if (! $promotion instanceof Promotion || ! $promotion->isRunning()
                || ($adj['code'] !== null && (! $coupon instanceof Coupon || ! $coupon->isUsableBy($order->customer_id)))) {
                throw CheckoutException::promotionUnavailable();
            }

            $this->assertPerCustomer($promotion, $order, $emailHash);
            $this->assertFirstOrder($promotion, $order);

            $promotion->increment('usage_count');
            $coupon?->increment('usage_count');

            $redemption = new PromotionRedemption;
            $redemption->forceFill([
                'promotion_id' => $promotion->id,
                'coupon_id' => $coupon?->id,
                'order_id' => $order->id,
                'customer_id' => $order->customer_id,
                'email_hash' => $emailHash,
                'amount' => $adj['amount']->amount,
                'status' => 'active',
            ])->save();

            $adjustment = new OrderAdjustment;
            $adjustment->forceFill([
                'order_id' => $order->id,
                'promotion_id' => $promotion->id,
                'coupon_code' => $adj['code'],
                'label' => $adj['label'],
                'target' => $adj['target'],
                'amount' => $adj['amount'],
                'created_at' => now(),
            ])->save();
        }
    }

    /** Sipariş iptalinde kullanım hakkı geri verilir (tek kullanımlık kupon yeniden kullanılabilir). */
    public function release(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $active = PromotionRedemption::query()->where('order_id', $order->id)->where('status', 'active')->lockForUpdate()->get();

            foreach ($active as $r) {
                Promotion::query()->whereKey($r->promotion_id)->where('usage_count', '>', 0)->decrement('usage_count');
                if ($r->coupon_id !== null) {
                    Coupon::query()->whereKey($r->coupon_id)->where('usage_count', '>', 0)->decrement('usage_count');
                }
                $r->forceFill(['status' => 'released'])->save();
            }
        });
    }

    private function assertPerCustomer(Promotion $promotion, Order $order, string $emailHash): void
    {
        if ($promotion->usage_limit_per_customer === null) {
            return;
        }

        $used = PromotionRedemption::query()->where('promotion_id', $promotion->id)->where('status', 'active')
            ->where(fn ($q) => $q->where('email_hash', $emailHash)->when($order->customer_id, fn ($w) => $w->orWhere('customer_id', $order->customer_id)))
            ->count();

        if ($used >= $promotion->usage_limit_per_customer) {
            throw CheckoutException::promotionUnavailable();
        }
    }

    /** "İlk sipariş" misafirde e-posta ile de kontrol edilir (çok hesapla tekrar kullanım). */
    private function assertFirstOrder(Promotion $promotion, Order $order): void
    {
        if (! $promotion->first_order_only) {
            return;
        }

        $previous = Order::query()->whereKeyNot($order->id)->where('status', '!=', OrderStatus::Cancelled)
            ->where(fn ($q) => $q->where('email', $order->email)->when($order->customer_id, fn ($w) => $w->orWhere('customer_id', $order->customer_id)))
            ->exists();

        if ($previous) {
            throw CheckoutException::promotionUnavailable();
        }
    }
}
