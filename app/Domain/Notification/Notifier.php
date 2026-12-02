<?php

declare(strict_types=1);

namespace App\Domain\Notification;

use App\Domain\Notification\Notifications\AdminAlert;
use App\Domain\Order\Models\Order;
use App\Models\User;
use App\Settings\MailSettings;
use Filament\Actions\Action;
use Filament\Notifications\Notification as PanelNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notify;

/**
 * Bildirimleri alıcılara yönlendirir.
 * - Sipariş bildirimleri her zaman SİPARİŞTEKİ e-posta/telefona gider (misafir ve üye aynı yol).
 * - Yönetici uyarıları: panel zili (yetkili kullanıcılar) + isteğe bağlı e-posta (Ayarlar → E-posta'daki adresler).
 */
final class Notifier
{
    public function order(Order $order, Notification $notification): void
    {
        $route = Notify::route('mail', $order->email);
        if (filled($order->phone)) {
            $route->route('sms', $order->phone);
        }
        $route->notify($notification);
    }

    /** Panel bildirimi; alıcı = izni olan aktif yöneticiler. */
    public function panel(string $permission, string $title, ?string $body = null, ?string $url = null, string $status = 'info'): void
    {
        $users = User::query()->where('is_active', true)->get()->filter(fn (User $u): bool => $u->can($permission));
        if ($users->isEmpty()) {
            return;
        }

        $n = PanelNotification::make()->title($title)->body($body)->status($status);
        if ($url !== null) {
            $n->actions([Action::make('open')->label('Aç')->url($url)->markAsRead()]);
        }
        $n->sendToDatabase($users);
    }

    public function adminMail(string $code, string $title, string $body, ?string $url = null): void
    {
        $emails = array_values(array_filter(resolve(MailSettings::class)->admin_notification_emails, fn (string $e): bool => (bool) filter_var($e, FILTER_VALIDATE_EMAIL)));
        if ($emails !== []) {
            Notify::route('mail', $emails)->notify(new AdminAlert($code, $title, $body, $url));
        }
    }
}
