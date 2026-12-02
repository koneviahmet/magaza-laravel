<?php

declare(strict_types=1);

namespace App\Domain\Notification\Notifications;

use App\Domain\Order\Enums\PaymentStatus;
use Illuminate\Notifications\Messages\MailMessage;

class OrderCancelled extends OrderNotification
{
    protected bool $mandatory = true;

    public function code(): string
    {
        return 'order.cancelled';
    }

    protected function buildMail(object $notifiable): MailMessage
    {
        $mail = $this->mail(__('Siparişiniz iptal edildi'))
            ->line(__(':no numaralı siparişiniz iptal edildi.', ['no' => $this->order->number]));

        if ($this->order->cancel_reason) {
            $mail->line(__('Sebep: :reason', ['reason' => $this->order->cancel_reason->getLabel()]));
        }
        if ($this->order->payment_status === PaymentStatus::Paid) {
            $mail->line(__('Ödemeniz, ödeme yönteminize göre en kısa sürede iade edilecektir. Bankanıza bağlı olarak hesabınıza yansıması birkaç gün sürebilir.'));
        }

        return $mail->action(__('Siparişimi görüntüle'), $this->orderUrl());
    }
}
