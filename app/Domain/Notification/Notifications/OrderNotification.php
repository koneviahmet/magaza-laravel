<?php

declare(strict_types=1);

namespace App\Domain\Notification\Notifications;

use App\Domain\Order\Models\Order;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;

/** Siparişle ilgili müşteri bildirimleri için ortak yardımcılar. */
abstract class OrderNotification extends StoreNotification
{
    public function __construct(public Order $order)
    {
        parent::__construct();
    }

    /** E-postadaki sipariş bağlantısı: 30 gün geçerli imzalı adres (giriş gerekmez). */
    protected function orderUrl(): string
    {
        return URL::temporarySignedRoute('store.order.signed', now()->addDays(30), ['number' => $this->order->number]);
    }

    /** @return array<string, string> */
    protected function templateVars(object $notifiable): array
    {
        return [
            'ad' => (string) $this->order->shippingAddress()->value('first_name'),
            'siparis_no' => $this->order->number,
            'tutar' => $this->order->grand_total->format(),
        ];
    }

    protected function mail(string $subject): MailMessage
    {
        return (new MailMessage)
            ->subject($subject.' — '.$this->order->number)
            ->greeting(__('Merhaba :name,', ['name' => self::md((string) $this->order->shippingAddress()->value('first_name'))]))
            ->salutation(__('Sevgilerimizle,')."\n".store()->name());
    }

    /** Sipariş özeti: HTML tablo (tüm metinler kaçışlı). MailMessage satırları satır sonlarını birleştirdiği için Markdown tablo kullanılmaz. */
    protected function summary(): HtmlString
    {
        $this->order->loadMissing(['items', 'adjustments']);
        $row = fn (string $name, string $qty, string $amount, bool $bold = false): string => sprintf(
            '<tr><td style="padding:6px 0;border-bottom:1px solid #e7e5e4">%s</td><td style="padding:6px 8px;text-align:center;border-bottom:1px solid #e7e5e4">%s</td><td style="padding:6px 0;text-align:right;border-bottom:1px solid #e7e5e4">%s</td></tr>',
            $bold ? '<strong>'.e($name).'</strong>' : e($name), e($qty), $bold ? '<strong>'.e($amount).'</strong>' : e($amount),
        );

        $rows = [];
        foreach ($this->order->items as $item) {
            $rows[] = $row($item->name.($item->variant_label ? " · {$item->variant_label}" : ''), (string) $item->quantity, $item->line_total->format());
        }
        foreach ($this->order->adjustments as $adj) {
            $rows[] = $row($adj->label, '', '−'.$adj->amount->format());
        }
        $rows[] = $row(__('Kargo'), '', $this->order->shipping_total->isZero() ? __('Ücretsiz') : $this->order->shipping_total->format());
        if (! $this->order->payment_fee_total->isZero()) {
            $rows[] = $row(__('Kapıda ödeme ücreti'), '', $this->order->payment_fee_total->format());
        }
        $rows[] = $row(__('Toplam'), '', $this->order->grand_total->format(), true);

        return new HtmlString('<table width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;margin:8px 0 16px">'.implode('', $rows).'</table>');
    }
}
