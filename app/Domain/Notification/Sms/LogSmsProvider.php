<?php

declare(strict_types=1);

namespace App\Domain\Notification\Sms;

use App\Domain\Notification\Models\NotificationLog;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Geliştirme/deneme: SMS göndermez, log'a yazar (numara maskeli). */
final class LogSmsProvider implements SmsProvider
{
    public function send(string $phone, string $message, bool $commercial = false): string
    {
        Log::info('SMS (gönderilmedi — log sürücüsü)', ['to' => NotificationLog::mask($phone), 'length' => mb_strlen($message), 'commercial' => $commercial]);

        return 'log-'.Str::lower(Str::random(12));
    }
}
