<?php

declare(strict_types=1);

namespace App\Domain\Notification\Notifications;

use App\Domain\Notification\Sms\SmsChannel;
use App\Domain\Notification\Support\NotificationTemplates;
use App\Settings\NotificationSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tüm mağaza bildirimlerinin tabanı: kuyrukta, veritabanı işlemi tamamlandıktan sonra,
 * yeniden deneme ile. Kapatılmış bildirim gönderilmez; SMS yalnızca seçili kodlarda ve SMS sürücüsü açıksa.
 */
abstract class StoreNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /** Kapatılamayan bildirimler (güvenlik/yasal). */
    protected bool $mandatory = false;

    public function __construct()
    {
        $this->afterCommit();
    }

    /** Bildirim kodu (ör. order.shipped) — ayarlar ve gönderim kaydı için. */
    abstract public function code(): string;

    /** E-posta içeriği (varsayılan metinler). Panelde düzenlenen konu/giriş/kapanış toMail()'de uygulanır. */
    abstract protected function buildMail(object $notifiable): MailMessage;

    /** @return array<string, string> Düzenlenebilir metinlerdeki yer tutucuların değerleri (NotificationTemplates::CATALOG) */
    protected function templateVars(object $notifiable): array
    {
        return [];
    }

    /** Markdown'a giren müşteri/ürün/ziyaretçi metinlerinde biçim ve bağlantı karakterleri etkisizleştirilir. */
    protected static function md(string $text): string
    {
        return addcslashes(strip_tags($text), '|*_`[]<>#\\!');
    }

    final public function toMail(object $notifiable): MailMessage
    {
        return resolve(NotificationTemplates::class)->apply($this->code(), $this->buildMail($notifiable), $this->templateVars($notifiable));
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        $settings = resolve(NotificationSettings::class);

        if (! $this->mandatory && ! $settings->enabled($this->code())) {
            return [];
        }

        $channels = ['mail'];
        if (method_exists($this, 'toSms') && $settings->sms_driver !== 'null' && in_array($this->code(), $settings->sms_codes, true)
            && method_exists($notifiable, 'routeNotificationFor') && filled($notifiable->routeNotificationFor('sms', $this))) {
            $channels[] = SmsChannel::class;
        }

        return $channels;
    }
}
