<?php

declare(strict_types=1);

namespace App\Domain\Notification\Notifications;

use App\Domain\Cart\Models\Cart;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;

/**
 * Terk edilmiş sepet hatırlatması — TİCARİ İLETİ kabul edilir (K-063): yalnızca ticari ileti izni olan alıcılara, tek sefer.
 * Bağlantı sepeti bu tarayıcıya geri yükler (imzalı, 7 gün).
 */
class AbandonedCartReminder extends StoreNotification
{
    public function __construct(public Cart $cart)
    {
        parent::__construct();
    }

    public function code(): string
    {
        return 'cart.abandoned';
    }

    protected function buildMail(object $notifiable): MailMessage
    {
        $names = $this->cart->items()->with('variant.product')->limit(3)->get()
            ->map(fn ($i): string => addcslashes(strip_tags((string) $i->variant?->product?->getTranslation('name', 'tr')), '*_[]`'))->filter()->implode(', ');

        return (new MailMessage)
            ->subject(__('Sepetinizdeki ürünler sizi bekliyor'))
            ->line(__('Sepetinizde ürünler kaldı: :names', ['names' => $names]))
            ->action(__('Sepetime dön'), URL::temporarySignedRoute('store.cart.restore', now()->addDays(7), ['cart' => $this->cart->id]))
            ->line(__('Bu e-postayı ticari ileti izniniz olduğu için aldınız. İzninizi hesabınızdan veya bize yazarak geri alabilirsiniz.'));
    }
}
