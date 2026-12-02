<?php

declare(strict_types=1);

namespace App\Domain\Notification\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;

/** Gönderim kaydı. Alıcı yalnızca maskeli tutulur (KVKK veri minimizasyonu). @property string $code @property string $status */
#[Guarded(['*'])]
class NotificationLog extends Model
{
    public const null UPDATED_AT = null;

    public static function mask(string $recipient): string
    {
        if (str_contains($recipient, '@')) {
            [$local, $domain] = explode('@', $recipient, 2);

            return mb_substr($local, 0, 1).'***@'.mb_substr($domain, 0, 1).'***.'.(str_contains($domain, '.') ? substr($domain, strrpos($domain, '.') + 1) : '');
        }

        $digits = preg_replace('/\D/', '', $recipient) ?? '';

        return strlen($digits) >= 4 ? '*** *** ** '.substr($digits, -2) : '***';
    }
}
