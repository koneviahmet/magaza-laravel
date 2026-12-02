<?php

declare(strict_types=1);

namespace App\Domain\Notification\Notifications;

use App\Domain\Order\Models\Shipment;
use Illuminate\Notifications\Messages\MailMessage;

/** Kargoya verildi — e-posta ve (açıksa) SMS. */
class OrderShipped extends OrderNotification
{
    public function code(): string
    {
        return 'order.shipped';
    }

    private function shipment(): ?Shipment
    {
        return $this->order->shipments()->latest('id')->first();
    }

    protected function buildMail(object $notifiable): MailMessage
    {
        $shipment = $this->shipment();
        $mail = $this->mail(__('Siparişiniz kargoya verildi'))
            ->line(__(':no numaralı siparişiniz yola çıktı.', ['no' => $this->order->number]));

        if ($shipment instanceof Shipment) {
            $mail->line(__('Kargo firması: **:carrier**', ['carrier' => self::md($shipment->carrierLabel())]));
            if ($shipment->tracking_number) {
                $mail->line(__('Takip numarası: `:no`', ['no' => self::md($shipment->tracking_number)]));
            }
        }

        return $shipment?->tracking_url
            ? $mail->action(__('Kargomu takip et'), $shipment->tracking_url)->line(__('[Sipariş sayfanız](:url)', ['url' => $this->orderUrl()]))
            : $mail->action(__('Siparişimi görüntüle'), $this->orderUrl());
    }

    /** @return array<string, string> */
    protected function templateVars(object $notifiable): array
    {
        $shipment = $this->shipment();

        return [...parent::templateVars($notifiable), 'kargo_firmasi' => (string) $shipment?->carrierLabel(), 'takip_no' => (string) $shipment?->tracking_number];
    }

    public function toSms(object $notifiable): string
    {
        $shipment = $this->shipment();

        return __(':store: :no numarali siparisiniz :carrier ile kargoya verildi.', [
            'store' => store()->name(), 'no' => $this->order->number, 'carrier' => $shipment?->carrierLabel() ?? '',
        ]).($shipment?->tracking_number ? ' '.__('Takip no: :t', ['t' => $shipment->tracking_number]) : '');
    }
}
