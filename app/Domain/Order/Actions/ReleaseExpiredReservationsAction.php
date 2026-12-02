<?php

declare(strict_types=1);

namespace App\Domain\Order\Actions;

use App\Domain\Catalog\Actions\RecordStockMovementAction;
use App\Domain\Catalog\Enums\StockMovementType;
use App\Domain\Order\Enums\CancelReason;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Events\OrderStatusChanged;
use App\Domain\Order\Models\Order;
use App\Domain\Order\Models\StockReservation;
use App\Domain\Payment\Models\Payment;
use App\Domain\Promotion\Actions\PromotionUsageActions;
use Illuminate\Support\Facades\DB;

/**
 * Süresi dolan rezervasyonlar: ödeme gelmediyse stok iade edilir ve sipariş iptal olur (sebep: payment_timeout).
 * Her sipariş kendi transaction'ında, sipariş satırı kilitlenerek işlenir.
 */
final readonly class ReleaseExpiredReservationsAction
{
    public function __construct(private RecordStockMovementAction $stock) {}

    public function handle(): int
    {
        $orderIds = StockReservation::query()->where('status', 'active')->where('expires_at', '<', now())
            ->distinct()->pluck('order_id');

        $released = 0;

        foreach ($orderIds as $orderId) {
            DB::transaction(function () use ($orderId, &$released): void {
                /** @var Order|null $order */
                $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();

                if ($order === null || $order->payment_status === PaymentStatus::Paid) {
                    return;
                }

                $reservations = $order->reservations()->where('status', 'active')->orderBy('product_variant_id')->with('variant')->get();

                foreach ($reservations as $reservation) {
                    $this->stock->handle($reservation->variant, $reservation->quantity, StockMovementType::Cancellation, "Sipariş {$order->number}: ödeme süresi doldu", reference: $order);
                    $reservation->forceFill(['status' => 'released'])->save();
                }

                Payment::query()->where('order_id', $order->id)->whereIn('status', ['created', 'pending'])
                    ->update(['status' => 'expired']);
                resolve(PromotionUsageActions::class)->release($order); // ödenmeyen siparişin kupon hakkı geri verilir

                $from = $order->status;
                $order->forceFill(['status' => OrderStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => CancelReason::PaymentTimeout, 'payment_status' => PaymentStatus::Failed])->save();
                $order->statusHistory()->forceCreate([
                    'from_status' => $from->value,
                    'to_status' => OrderStatus::Cancelled->value,
                    'actor_type' => 'system',
                    'reason' => 'payment_timeout',
                ]);

                DB::afterCommit(fn () => event(new OrderStatusChanged($order, $from, OrderStatus::Cancelled)));
                $released++;
            });
        }

        return $released;
    }
}
