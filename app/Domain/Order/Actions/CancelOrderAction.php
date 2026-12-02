<?php

declare(strict_types=1);

namespace App\Domain\Order\Actions;

use App\Domain\Catalog\Actions\RecordStockMovementAction;
use App\Domain\Catalog\Enums\StockMovementType;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Order\Data\Actor;
use App\Domain\Order\Enums\CancelReason;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Models\Order;
use App\Domain\Order\Models\OrderItem;
use App\Domain\Order\Models\StockReservation;
use App\Domain\Payment\Models\Payment;
use App\Domain\Promotion\Actions\PromotionUsageActions;
use Illuminate\Support\Facades\DB;

/**
 * Sipariş iptali: durum geçişi + stok iadesi (kargoya verilmemiş adetler) + bekleyen ödemeleri sonlandırma.
 * Ödenmiş siparişte para iadesi otomatik yapılmaz: sipariş "iade bekleniyor" olarak işaretlenir
 * (sağlayıcı iade API'leri doğrulanınca otomatikleşecek).
 */
final readonly class CancelOrderAction
{
    public function __construct(
        private TransitionOrderStatusAction $transition,
        private RecordStockMovementAction $stock,
    ) {}

    public function handle(Order $order, Actor $actor, CancelReason $reason, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $actor, $reason, $note): Order {
            $locked = $this->transition->handle($order, OrderStatus::Cancelled, $actor, $note ?? $reason->getLabel(), ['reason' => $reason->value]);

            // Kargoya verilmiş adetler stoğa dönmez (iade gelince RMA ile döner).
            $shipped = DB::table('shipment_items')->join('shipments', 'shipments.id', '=', 'shipment_items.shipment_id')
                ->where('shipments.order_id', $locked->id)->groupBy('order_item_id')
                ->selectRaw('order_item_id, SUM(quantity) as qty')->pluck('qty', 'order_item_id');

            $items = $locked->items()->whereNotNull('product_variant_id')->orderBy('product_variant_id')->get();
            foreach ($items as $item) {
                /** @var OrderItem $item */
                $returnable = $item->quantity - (int) ($shipped[$item->id] ?? 0);
                $variant = ProductVariant::query()->withTrashed()->find($item->product_variant_id);

                if ($returnable > 0 && $variant !== null) {
                    $this->stock->handle($variant, $returnable, StockMovementType::Cancellation, "Sipariş {$locked->number} iptal", reference: $locked);
                }
            }

            resolve(PromotionUsageActions::class)->release($locked); // kupon hakkı geri verilir
            StockReservation::query()->where('order_id', $locked->id)->whereIn('status', ['active', 'committed'])->update(['status' => 'released']);
            Payment::query()->where('order_id', $locked->id)->whereIn('status', ['created', 'pending'])->update(['status' => 'expired']);

            $locked->forceFill([
                'cancel_reason' => $reason,
                'reserved_until' => null,
                // Ödenmişse para iadesi gerekir; ödenmemişse bekleyen ödeme kapanır.
                'payment_status' => $locked->payment_status === PaymentStatus::Paid ? PaymentStatus::Paid : PaymentStatus::Failed,
            ])->save();

            activity('orders')->performedOn($locked)->withProperties(['reason' => $reason->value, 'actor' => $actor->type])->log('Sipariş iptal edildi');

            return $locked;
        });
    }
}
