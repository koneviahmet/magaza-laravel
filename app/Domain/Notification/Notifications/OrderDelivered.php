<?php

declare(strict_types=1);

namespace App\Domain\Notification\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class OrderDelivered extends OrderNotification
{
    public function code(): string
    {
        return 'order.delivered';
    }

    protected function buildMail(object $notifiable): MailMessage
    {
        $mail = $this->mail(__('Siparişiniz teslim edildi'))
            ->line(__(':no numaralı siparişiniz teslim edildi. Güzel günlerde kullanmanızı dileriz.', ['no' => $this->order->number]));

        if ($this->order->return_window_ends_at) {
            $mail->line(__('Cayma hakkınızı :date tarihine kadar sipariş sayfanızdan kullanabilirsiniz.', ['date' => $this->order->return_window_ends_at->timezone(config('app.timezone'))->format('d.m.Y')]));
        }

        return $mail->action(__('Siparişimi görüntüle'), $this->orderUrl());
    }
}
