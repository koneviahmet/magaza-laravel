<?php

declare(strict_types=1);

namespace App\Domain\Notification\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class PaymentReceived extends OrderNotification
{
    public function code(): string
    {
        return 'order.payment_received';
    }

    protected function buildMail(object $notifiable): MailMessage
    {
        return $this->mail(__('Ödemeniz alındı'))
            ->line(__(':no numaralı siparişinizin ödemesi (:amount) alındı. Siparişinizi hazırlamaya başlıyoruz.', ['no' => $this->order->number, 'amount' => $this->order->grand_total->format()]))
            ->action(__('Siparişimi görüntüle'), $this->orderUrl());
    }
}
