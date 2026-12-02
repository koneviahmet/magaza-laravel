<?php

declare(strict_types=1);

namespace App\Domain\Order\Actions;

use App\Domain\Order\Data\Actor;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Events\OrderStatusChanged;
use App\Domain\Order\Exceptions\OrderException;
use App\Domain\Order\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Sipariş durumunu değiştirmenin tek yolu: satır kilitlenir, durum kilitten sonra yeniden okunur,
 * geçiş tablosu + aktör kontrol edilir, zaman damgası ve durum geçmişi yazılır.
 * Çağıran transaction içindeyse aynı transaction'a katılır.
 */
final class TransitionOrderStatusAction
{
    /** @param array<string, mixed> $meta kişisel veri yazılmaz */
    public function handle(Order $order, OrderStatus $to, Actor $actor, ?string $reason = null, array $meta = []): Order
    {
        return DB::transaction(function () use ($order, $to, $actor, $reason, $meta): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! $from->canTransitionTo($to, $actor->type)) {
                throw OrderException::invalidTransition($from, $to);
            }

            $stamp = match ($to) {
                OrderStatus::Confirmed => 'confirmed_at',
                OrderStatus::Shipped => 'shipped_at',
                OrderStatus::Delivered => 'delivered_at',
                OrderStatus::Cancelled => 'cancelled_at',
                default => null,
            };

            $locked->forceFill(['status' => $to, ...($stamp !== null ? [$stamp => now()] : [])])->save();

            $locked->statusHistory()->forceCreate([
                'from_status' => $from->value,
                'to_status' => $to->value,
                'actor_type' => $actor->type,
                'actor_id' => $actor->id,
                'reason' => $reason !== null ? mb_substr($reason, 0, 500) : null,
                'meta' => $meta === [] ? null : $meta,
            ]);

            $order->setRawAttributes($locked->getAttributes(), true);

            DB::afterCommit(fn () => event(new OrderStatusChanged($locked, $from, $to)));

            return $locked;
        });
    }
}
