<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Models\User;

/**
 * Panelde oturumdaki personel. `auth()->user()` iki guard'ın (personel, müşteri) birleşik tipini döndürür;
 * panel her zaman `web` guard'ı ile çalışır — Action'lara tip güvenli personel kullanıcısı verilir.
 */
final class Admin
{
    public static function user(): ?User
    {
        $user = auth('web')->user();

        return $user instanceof User ? $user : null;
    }

    public static function id(): ?int
    {
        return self::user()?->id;
    }
}
