<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Catalog\Events\ProductBackInStock;
use App\Domain\Catalog\Events\StockLow;
use App\Domain\Catalog\Models\ProductReview;
use App\Domain\Content\Models\ContactMessage;
use App\Domain\Notification\Actions\StockAlertActions;
use App\Domain\Notification\Models\NotificationLog;
use App\Domain\Notification\Notifications\OrderCancelled;
use App\Domain\Notification\Notifications\OrderConfirmation;
use App\Domain\Notification\Notifications\OrderDelivered;
use App\Domain\Notification\Notifications\OrderNotification;
use App\Domain\Notification\Notifications\OrderShipped;
use App\Domain\Notification\Notifications\PaymentReceived;
use App\Domain\Notification\Notifications\ReturnUpdated;
use App\Domain\Notification\Notifications\StoreNotification;
use App\Domain\Notification\Notifier;
use App\Domain\Notification\Sms\SmsChannel;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\ReturnStatus;
use App\Domain\Order\Events\OrderPlaced;
use App\Domain\Order\Events\OrderStatusChanged;
use App\Domain\Order\Events\ReturnStatusChanged;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Events\PaymentNeedsReview;
use App\Filament\Resources\Content\ContactMessageResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Settings\NotificationSettings;
use App\Support\Auth\Permissions;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Olay → bildirim eşlemesi ve gönderim kaydı. İş akışı kodu bildirimleri bilmez; yalnızca olay yayar. */
class NotificationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(function (OrderPlaced $event): void {
            $order = $event->order;
            $notifier = resolve(Notifier::class);
            // Kartla ödemede teyit, ödeme alınınca gider (ödenmeyen denemeye e-posta yok).
            if ($order->payment_method !== PaymentMethod::Card->value) {
                $notifier->order($order, new OrderConfirmation($order));
                $this->announceOrder($order);
            }
        });

        Event::listen(function (OrderStatusChanged $event): void {
            $order = $event->order;
            $notifier = resolve(Notifier::class);
            $isCard = $order->payment_method === PaymentMethod::Card->value;

            if ($event->from === OrderStatus::PendingPayment && $event->to === OrderStatus::Confirmed) {
                if ($isCard) {
                    $notifier->order($order, new OrderConfirmation($order));
                    $this->announceOrder($order);
                } else {
                    $notifier->order($order, new PaymentReceived($order));
                }

                return;
            }

            match ($event->to) {
                OrderStatus::Shipped => $notifier->order($order, new OrderShipped($order)),
                OrderStatus::Delivered => $notifier->order($order, new OrderDelivered($order)),
                // Kartla ödenmemiş deneme iptal edilirse müşteriye "iptal" gönderilmez (teyit de gitmemişti).
                OrderStatus::Cancelled => $isCard && $event->from === OrderStatus::PendingPayment ? null : $notifier->order($order, new OrderCancelled($order)),
                OrderStatus::OnHold => $notifier->panel(Permissions::ManageOrders->value, "Sipariş incelemede: {$order->number}", null, OrderResource::getUrl('view', ['record' => $order], panel: 'admin'), 'warning'),
                default => null,
            };
        });

        Event::listen(function (PaymentNeedsReview $event): void {
            $url = OrderResource::getUrl('view', ['record' => $event->order], panel: 'admin');
            $title = "Ödeme incelemesi gerekli: {$event->order->number}";
            resolve(Notifier::class)->panel(Permissions::ManagePayments->value, $title, $event->reason, $url, 'danger');
            resolve(Notifier::class)->adminMail('admin.payment.review', $title, 'Sebep kodu: '.$event->reason, $url);
        });

        Event::listen(function (ReturnStatusChanged $event): void {
            if ($event->rma->status !== ReturnStatus::Closed) {
                resolve(Notifier::class)->order($event->rma->order, new ReturnUpdated($event->rma->order, $event->rma));
            }
            if ($event->rma->status === ReturnStatus::Requested) {
                resolve(Notifier::class)->panel(Permissions::ManageOrders->value, "Yeni iade talebi: {$event->rma->number}", null, url(trim((string) config('store.admin_path'), '/').'/iadeler'), 'warning');
            }
        });

        Event::listen(function (StockLow $event): void {
            $name = (string) $event->variant->product?->getTranslation('name', 'tr');
            resolve(Notifier::class)->panel(Permissions::ManageCatalog->value, 'Düşük stok', "{$name} ({$event->variant->sku}): {$event->variant->stock_quantity} adet kaldı", null, 'warning');
        });

        Event::listen(fn (ProductBackInStock $event) => resolve(StockAlertActions::class)->dispatchFor($event->variant));

        ProductReview::created(function (ProductReview $review): void {
            if ($review->status->value === 'pending') {
                resolve(Notifier::class)->panel(Permissions::ManageCatalog->value, 'Onay bekleyen yorum', mb_substr($review->title ?? $review->body, 0, 80));
            }
        });

        ContactMessage::created(function (ContactMessage $message): void {
            $url = ContactMessageResource::getUrl(panel: 'admin');
            resolve(Notifier::class)->panel(Permissions::ViewCustomers->value, 'Yeni iletişim mesajı', $message->subject, $url);
            resolve(Notifier::class)->adminMail('admin.contact', 'Yeni iletişim mesajı', 'Konu: '.$message->subject, $url);
        });

        // Gönderim kaydı (alıcı maskeli).
        Event::listen(fn (NotificationSent $e) => $this->log($e->notifiable, $e->notification, $e->channel, 'sent', is_string($e->response) ? $e->response : null));
        Event::listen(fn (NotificationFailed $e) => $this->log($e->notifiable, $e->notification, $e->channel, 'failed', null, mb_substr((string) ($e->data['message'] ?? ''), 0, 255)));
    }

    private function announceOrder(Order $order): void
    {
        $notifier = resolve(Notifier::class);
        $url = OrderResource::getUrl('view', ['record' => $order], panel: 'admin');
        $title = "Yeni sipariş: {$order->number}";
        $body = $order->grand_total->format().' · '.(PaymentMethod::tryFrom((string) $order->payment_method)?->getLabel() ?? '');
        $notifier->panel(Permissions::ViewOrders->value, $title, $body, $url, 'success');
        if (resolve(NotificationSettings::class)->admin_new_order_mail) {
            $notifier->adminMail('admin.order.new', $title, $body, $url);
        }
    }

    private function log(object $notifiable, object $notification, string $channel, string $status, ?string $providerId = null, ?string $error = null): void
    {
        if (! $notification instanceof StoreNotification) {
            return;
        }

        $name = $channel === SmsChannel::class ? 'sms' : $channel;
        $to = method_exists($notifiable, 'routeNotificationFor') ? $notifiable->routeNotificationFor($name, $notification) : null;
        $to = is_array($to) ? (string) (array_key_first($to) === 0 ? $to[0] : array_key_first($to)) : (string) $to;
        $related = $notification instanceof OrderNotification ? $notification->order : null;

        NotificationLog::query()->forceCreate([
            'code' => $notification->code(),
            'channel' => $name,
            'recipient_masked' => $to !== '' ? NotificationLog::mask($to) : null,
            'related_type' => $related?->getMorphClass(),
            'related_id' => $related?->getKey(),
            'status' => $status,
            'provider_message_id' => $providerId !== null ? mb_substr($providerId, 0, 64) : null,
            'error' => $error,
            'created_at' => now(),
        ]);
    }
}
