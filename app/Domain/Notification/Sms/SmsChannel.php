<?php

declare(strict_types=1);

namespace App\Domain\Notification\Sms;

use App\Settings\NotificationSettings;
use Illuminate\Notifications\Notification;

/** Laravel bildirim kanalı: `toSms()` metnini seçili sağlayıcıyla gönderir. */
final class SmsChannel
{
    public function send(object $notifiable, Notification $notification): ?string
    {
        $phone = method_exists($notifiable, 'routeNotificationFor') ? $notifiable->routeNotificationFor('sms', $notification) : null;
        if (! is_string($phone) || $phone === '' || ! method_exists($notification, 'toSms')) {
            return null;
        }

        return self::provider()->send($phone, (string) $notification->toSms($notifiable));
    }

    public static function provider(): SmsProvider
    {
        $s = resolve(NotificationSettings::class);

        return match ($s->sms_driver) {
            'netgsm' => filled($s->netgsm_username) && filled($s->netgsm_password) && filled($s->sms_header)
                ? new NetgsmProvider((string) $s->netgsm_username, (string) $s->netgsm_password, (string) $s->sms_header)
                : throw new SmsException('Netgsm bilgileri eksik (abone no, şifre, gönderici adı).'),
            default => new LogSmsProvider,
        };
    }
}
