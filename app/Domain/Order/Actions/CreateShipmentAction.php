<?php

declare(strict_types=1);

namespace App\Domain\Order\Actions;

use App\Domain\Order\Data\Actor;
use App\Domain\Order\Enums\Carrier;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Exceptions\OrderException;
use App\Domain\Order\Models\Order;
use App\Domain\Order\Models\Shipment;
use App\Settings\OrderSettings;
use Illuminate\Support\Facades\DB;

/**
 * Kargoya verme (kısmi gönderi destekli). Gönderilen adet, kalan adeti aşamaz (kilitli kontrol).
 * İlk gönderide sipariş "Kargoda" olur. Takip linki panelde tanımlı şablondan üretilir.
 */
final readonly class CreateShipmentAction
{
    public function __construct(private TransitionOrderStatusAction $transition) {}

    /**
     * @param  array<int, int>|null  $quantities  order_item_id => adet; null = kalanların tamamı
     */
    public function handle(Order $order, Carrier $carrier, ?string $trackingNumber, Actor $actor, ?array $quantities = null, ?string $carrierName = null): Shipment
    {
        return DB::transaction(function () use ($order, $carrier, $trackingNumber, $actor, $quantities, $carrierName): Shipment {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [OrderStatus::Preparing, OrderStatus::Shipped], true)) {
                throw OrderException::invalidTransition($locked->status, OrderStatus::Shipped);
            }

            $remaining = $this->remaining($locked);
            $lines = [];

            foreach ($locked->items()->get() as $item) {
                $want = $quantities === null ? $remaining[$item->id] : (int) ($quantities[$item->id] ?? 0);
                if ($want <= 0) {
                    continue;
                }
                if ($want > $remaining[$item->id]) {
                    throw OrderException::shipmentExceeds($item->name);
                }
                $lines[$item->id] = $want;
            }

            if ($lines === []) {
                throw OrderException::nothingToShip();
            }

            $tracking = $trackingNumber !== null ? mb_substr(trim(strip_tags($trackingNumber)), 0, 64) : null;
            $template = resolve(OrderSettings::class)->carrier_tracking_url_templates[$carrier->value] ?? null;

            $shipment = new Shipment;
            $shipment->forceFill([
                'order_id' => $locked->id,
                'carrier' => $carrier,
                'carrier_name' => $carrier === Carrier::Other ? mb_substr((string) $carrierName, 0, 100) : null,
                'tracking_number' => $tracking,
                'tracking_url' => $tracking && is_string($template) && str_starts_with($template, 'https://')
                    ? str_replace('{tracking}', rawurlencode($tracking), $template) : null,
                'status' => 'shipped',
                'shipped_at' => now(),
                'created_by' => $actor->type === 'admin' ? $actor->id : null,
            ])->save();

            foreach ($lines as $itemId => $qty) {
                $shipment->items()->forceCreate(['order_item_id' => $itemId, 'quantity' => $qty]);
            }

            if ($locked->status === OrderStatus::Preparing) {
                $this->transition->handle($locked, OrderStatus::Shipped, $actor, null, ['shipment' => $shipment->id]);
            }

            return $shipment;
        });
    }

    /** @return array<int, int> order_item_id => kargoya verilmemiş adet */
    public function remaining(Order $order): array
    {
        $shipped = DB::table('shipment_items')->join('shipments', 'shipments.id', '=', 'shipment_items.shipment_id')
            ->where('shipments.order_id', $order->id)->groupBy('order_item_id')
            ->selectRaw('order_item_id, SUM(quantity) as qty')->pluck('qty', 'order_item_id');

        return $order->items()->get()->mapWithKeys(fn ($i): array => [$i->id => max(0, $i->quantity - (int) ($shipped[$i->id] ?? 0))])->all();
    }
}
