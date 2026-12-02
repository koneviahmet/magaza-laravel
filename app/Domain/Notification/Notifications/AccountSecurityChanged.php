<?php

declare(strict_types=1);

namespace App\Domain\Notification\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Hesap güvenliği değişti (2FA açıldı/kapatıldı) — kapatılamaz; hesap ele geçirildiyse sahibi haberdar olur. */
class AccountSecurityChanged extends StoreNotification
{
    protected bool $mandatory = true;

    public function __construct(public bool $twoFactorEnabled)
    {
        parent::__construct();
    }

    public function code(): string
    {
        return 'account.security';
    }

    protected function buildMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->twoFactorEnabled ? __('İki adımlı doğrulama açıldı') : __('İki adımlı doğrulama kapatıldı'))
            ->greeting(__('Merhaba,'))
            ->line($this->twoFactorEnabled
                ? __('Hesabınızda iki adımlı doğrulama açıldı. Bundan sonra girişte doğrulama kodu istenecek.')
                : __('Hesabınızda iki adımlı doğrulama kapatıldı.'))
            ->line(__('Bu işlemi siz yapmadıysanız hemen şifrenizi değiştirin ve bizimle iletişime geçin.'))
            ->action(__('Hesap güvenliği'), route('store.account.security'))
            ->salutation(store()->name());
    }
}
