<?php

declare(strict_types=1);

namespace App\Domain\Notification\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Yönetici e-posta uyarısı (yeni sipariş, düşük stok, iletişim mesajı…). Kişisel veri en aza indirilir. */
class AdminAlert extends StoreNotification
{
    protected bool $mandatory = true;

    public function __construct(public string $alertCode, public string $title, public string $body, public ?string $url = null)
    {
        parent::__construct();
    }

    public function code(): string
    {
        return $this->alertCode;
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    protected function buildMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject('['.store()->name().'] '.$this->title)->greeting(self::md($this->title))->line(self::md($this->body));

        return $this->url ? $mail->action(__('Panelde aç'), $this->url) : $mail;
    }
}
