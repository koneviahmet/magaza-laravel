<?php

declare(strict_types=1);

namespace App\Listeners\Admin;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;

/** Yönetici giriş ve başarısız giriş denemelerini denetim kaydına yazar. */
class RecordAdminLogin
{
    public function handleLogin(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $event->user->forceFill(['last_login_at' => now()])->saveQuietly();

        activity('auth')->causedBy($event->user)->performedOn($event->user)
            ->withProperties(['ip' => request()->ip()])
            ->log('Giriş yapıldı');
    }

    public function handleFailed(Failed $event): void
    {
        $email = (string) ($event->credentials['email'] ?? '');

        // Şifre asla loglanmaz; e-posta maskelenir.
        activity('auth')
            ->withProperties(['email' => self::mask($email), 'ip' => request()->ip(), 'guard' => $event->guard])
            ->log('Başarısız giriş denemesi');
    }

    public static function mask(string $email): string
    {
        if (! str_contains($email, '@')) {
            return '***';
        }

        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 1).'***@'.$domain;
    }
}
