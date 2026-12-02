<?php

declare(strict_types=1);

namespace Plugins\Webhook;

use App\Domain\Order\Events\OrderPlaced;
use App\Domain\Order\Events\OrderStatusChanged;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Events\PaymentSucceeded;
use App\Support\Plugins\AbstractPlugin;
use Filament\Panel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Plugins\Webhook\Filament\DeliveryResource;

/**
 * Webhook bildirimleri (örnek eklenti, Faz 22.7): çekirdek olayları dinler, kendi tablosuna yazar, panelde kaynak ve izin ekler.
 * Gövde yalnızca sipariş özeti taşır — müşteri adı, adresi, e-postası GÖNDERİLMEZ (KVKK: veri en aza indirme).
 */
final class Plugin extends AbstractPlugin
{
    protected function bootPlugin(): void
    {
        Event::listen(OrderPlaced::class, fn (OrderPlaced $e) => $this->send('order_placed', 'order.placed', $e->order));
        Event::listen(OrderStatusChanged::class, fn (OrderStatusChanged $e) => $this->send('order_status', 'order.status_changed', $e->order, ['from' => $e->from->value, 'to' => $e->to->value]));
        Event::listen(PaymentSucceeded::class, fn (PaymentSucceeded $e) => $this->send('payment_succeeded', 'payment.succeeded', $e->order));
    }

    public function panel(Panel $panel): void
    {
        $panel->resources([DeliveryResource::class]);
    }

    /** @param array<string, mixed> $extra */
    private function send(string $toggle, string $event, Order $order, array $extra = []): void
    {
        if ($this->setting($toggle) !== true || blank($this->setting('url'))) {
            return;
        }

        dispatch(new SendWebhook((string) Str::uuid(), $event, $order->number, [
            'order' => [
                'number' => $order->number,
                'status' => $order->status->value,
                'payment_status' => $order->payment_status->value,
                'total' => $order->grand_total->amount,
                'currency' => $order->grand_total->currency->value,
                'placed_at' => $order->placed_at->toIso8601String(),
            ],
            ...$extra,
        ]))->afterCommit();
    }
}
