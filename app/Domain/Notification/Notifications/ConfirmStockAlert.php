<?php

declare(strict_types=1);

namespace App\Domain\Notification\Notifications;

use App\Domain\Notification\Models\StockAlert;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;

/** Misafir stok alarmı onayı (başkası adına talep ve kötüye kullanımı engeller). */
class ConfirmStockAlert extends StoreNotification
{
    protected bool $mandatory = true;

    public function __construct(public StockAlert $alert)
    {
        parent::__construct();
    }

    public function code(): string
    {
        return 'stock.confirm';
    }

    protected function buildMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Stok bildirimi talebinizi onaylayın'))
            ->line(__('Ürün stoğa girdiğinde size haber vermemiz için talebinizi onaylayın. Siz istemediyseniz bu e-postayı yok sayın.'))
            ->action(__('Talebi onayla'), URL::temporarySignedRoute('store.stock-alert.confirm', now()->addDays(3), ['alert' => $this->alert->id]));
    }
}
