<?php

declare(strict_types=1);

namespace App\Domain\Order\Actions\Returns;

use App\Domain\Catalog\Actions\RecordStockMovementAction;
use App\Domain\Catalog\Enums\StockMovementType;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Order\Actions\TransitionOrderStatusAction;
use App\Domain\Order\Data\Actor;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Enums\ReturnReason;
use App\Domain\Order\Enums\ReturnStatus;
use App\Domain\Order\Events\ReturnStatusChanged;
use App\Domain\Order\Exceptions\OrderException;
use App\Domain\Order\Models\Order;
use App\Domain\Order\Models\OrderItem;
use App\Domain\Order\Models\ReturnRequest;
use App\Domain\Shared\ValueObjects\Money;
use App\Settings\OrderSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * İade/değişim (RMA) akışı: talep → onay/ret → ürün teslim alındı (stoğa dönüş) → iade kaydı.
 * Para iadesi sağlayıcı API'si doğrulanana kadar panelde ELLE yapılır ve burada kaydedilir.
 */
final readonly class ReturnActions
{
    public function __construct(
        private RecordStockMovementAction $stock,
        private TransitionOrderStatusAction $transition,
    ) {}

    /** @param array<int, int> $quantities order_item_id => adet */
    public function request(Order $order, array $quantities, ReturnReason $reason, ?string $note, Actor $actor): ReturnRequest
    {
        $settings = resolve(OrderSettings::class);

        return DB::transaction(function () use ($order, $quantities, $reason, $note, $actor, $settings): ReturnRequest {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $settings->returns_enabled) {
                throw OrderException::returnNotAllowed('iade talepleri kapalı.');
            }
            if ($locked->status !== OrderStatus::Delivered) {
                throw OrderException::returnNotAllowed('sipariş henüz teslim edilmedi.');
            }
            if ($reason === ReturnReason::Withdrawal && $locked->return_window_ends_at?->isPast()) {
                throw OrderException::returnNotAllowed('cayma süresi doldu.');
            }

            $already = $this->requestedQuantities($locked->id);

            $lines = [];
            foreach ($locked->items()->get() as $item) {
                $want = (int) ($quantities[$item->id] ?? 0);
                if ($want <= 0) {
                    continue;
                }
                if ($want > $item->quantity - (int) ($already[$item->id] ?? 0)) {
                    throw OrderException::returnNotAllowed("\"{$item->name}\" için iade edilebilecek adet aşıldı.");
                }
                $lines[$item->id] = $want;
            }

            if ($lines === []) {
                throw OrderException::returnNotAllowed('iade edilecek ürün seçilmedi.');
            }

            $rma = new ReturnRequest;
            $rma->forceFill([
                'number' => $this->number(),
                'order_id' => $locked->id,
                'customer_id' => $locked->getAttribute('customer_id'),
                'type' => 'refund',
                'status' => ReturnStatus::Requested,
                'reason' => $reason,
                'customer_note' => $note !== null ? mb_substr(strip_tags($note), 0, 1000) : null,
                'requested_at' => now(),
            ])->save();

            foreach ($lines as $itemId => $qty) {
                $rma->items()->forceCreate(['order_item_id' => $itemId, 'quantity' => $qty]);
            }

            activity('orders')->performedOn($locked)->withProperties(['rma' => $rma->number, 'actor' => $actor->type])->log('İade talebi oluşturuldu');
            DB::afterCommit(fn () => event(new ReturnStatusChanged($rma)));

            return $rma;
        });
    }

    /**
     * Sipariş satırı başına hâlâ iade talep edilebilecek adet (reddedilen talepler sayılmaz).
     *
     * @return array<int, int> order_item_id => adet
     */
    public function returnable(Order $order): array
    {
        if ($order->status !== OrderStatus::Delivered) {
            return [];
        }

        $taken = $this->requestedQuantities($order->id);

        return $order->items()->get()->mapWithKeys(fn (OrderItem $i): array => [$i->id => max(0, $i->quantity - (int) ($taken[$i->id] ?? 0))])->all();
    }

    /** @return Collection<int, int|string> order_item_id => talep edilmiş adet */
    private function requestedQuantities(int $orderId): Collection
    {
        return DB::table('return_request_items')->join('return_requests', 'return_requests.id', '=', 'return_request_items.return_request_id')
            ->where('return_requests.order_id', $orderId)->where('return_requests.status', '!=', ReturnStatus::Rejected->value)
            ->groupBy('order_item_id')->selectRaw('order_item_id, SUM(quantity) as qty')->pluck('qty', 'order_item_id');
    }

    public function approve(ReturnRequest $rma, ?string $returnCode, ?string $note): void
    {
        $this->move($rma, ReturnStatus::Approved, ['approved_at' => now(), 'return_code' => $returnCode ? mb_substr($returnCode, 0, 64) : null, 'admin_note' => $note]);
    }

    public function reject(ReturnRequest $rma, string $note): void
    {
        $this->move($rma, ReturnStatus::Rejected, ['admin_note' => $note, 'closed_at' => now()]);
    }

    /** @param array<int, bool> $restock return_request_item_id => stoğa geri alınsın mı */
    public function receive(ReturnRequest $rma, array $restock): void
    {
        DB::transaction(function () use ($rma, $restock): void {
            $this->move($rma, ReturnStatus::Received, ['received_at' => now()]);

            foreach ($rma->items()->with('orderItem')->get() as $line) {
                $back = (bool) ($restock[$line->id] ?? false);
                $line->forceFill(['restock' => $back, 'condition' => $back ? 'sellable' : 'damaged'])->save();
                $variantId = $line->orderItem?->product_variant_id;
                $variant = $variantId ? ProductVariant::query()->withTrashed()->find($variantId) : null;

                if ($back && $variant !== null) {
                    $this->stock->handle($variant, $line->quantity, StockMovementType::Return, "İade {$rma->number}", reference: $rma->order);
                }
            }
        });
    }

    /** İade tutarını kaydeder (para iadesi sağlayıcı panelinden/elle yapılmış olmalı). */
    public function refund(ReturnRequest $rma, Money $amount, Actor $actor): void
    {
        DB::transaction(function () use ($rma, $amount, $actor): void {
            $this->move($rma, ReturnStatus::Refunded, ['refund_amount' => $amount, 'closed_at' => now()]);

            foreach ($rma->items()->get() as $line) {
                OrderItem::query()->whereKey($line->order_item_id)->increment('refunded_quantity', $line->quantity);
            }

            /** @var Order $order */
            $order = Order::query()->whereKey($rma->order_id)->lockForUpdate()->firstOrFail();
            $fully = $order->items()->get()->every(fn (OrderItem $i): bool => $i->refunded_quantity >= $i->quantity);

            $order->forceFill(['payment_status' => $fully ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded])->save();

            if ($fully && $order->status === OrderStatus::Delivered) {
                $this->transition->handle($order, OrderStatus::Refunded, $actor, "İade {$rma->number}");
            }

            activity('orders')->performedOn($order)->withProperties(['rma' => $rma->number, 'amount' => $amount->amount])->log('İade kaydedildi');
        });
    }

    /** @param array<string, mixed> $attributes */
    private function move(ReturnRequest $rma, ReturnStatus $to, array $attributes): void
    {
        $locked = ReturnRequest::query()->whereKey($rma->id)->lockForUpdate()->firstOrFail();

        if (! in_array($to, $locked->status->next(), true)) {
            throw OrderException::returnNotAllowed("\"{$locked->status->getLabel()}\" durumundaki talep \"{$to->getLabel()}\" yapılamaz.");
        }

        $locked->forceFill(['status' => $to, ...$attributes])->save();
        $rma->setRawAttributes($locked->getAttributes(), true);
        DB::afterCommit(fn () => event(new ReturnStatusChanged($locked)));
    }

    private function number(): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Z0-9]/i', '', store()->orderPrefix()) ?: 'ORD').'R';
        $year = (int) now('Europe/Istanbul')->year;
        DB::table('order_number_sequences')->insertOrIgnore(['prefix' => $prefix, 'year' => $year, 'last_value' => 0]);
        $n = (int) DB::table('order_number_sequences')->where('prefix', $prefix)->where('year', $year)->lockForUpdate()->value('last_value') + 1;
        DB::table('order_number_sequences')->where('prefix', $prefix)->where('year', $year)->update(['last_value' => $n]);

        return sprintf('%s-%d-%05d', $prefix, $year, $n);
    }
}
