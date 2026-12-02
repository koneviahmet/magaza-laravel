<?php

declare(strict_types=1);

namespace App\Domain\Content\Actions;

use App\Domain\Content\Models\ContactMessage;
use App\Domain\Legal\Actions\ConsentRecorder;

/** İletişim formu mesajını kaydeder (panelde "İletişim mesajları"). Metin düz yazı olarak saklanır. */
final class SubmitContactMessageAction
{
    /** @param array{name: string, email: string, phone?: string|null, subject: string, message: string, order_number?: string|null} $data */
    public function handle(array $data, ?string $ip): ContactMessage
    {
        $clean = fn (?string $v, int $max): ?string => $v === null || trim($v) === '' ? null : mb_substr(trim(strip_tags($v)), 0, $max);

        $message = new ContactMessage;
        $message->forceFill([
            'name' => $clean($data['name'], 120),
            'email' => mb_strtolower(trim($data['email'])),
            'phone' => $clean($data['phone'] ?? null, 20),
            'subject' => $clean($data['subject'], 160),
            'message' => $clean($data['message'], 5000),
            'order_number' => $clean($data['order_number'] ?? null, 32),
            'status' => 'new',
            'ip_hash' => $ip !== null ? hash('sha256', $ip.config('app.key')) : null,
        ])->save();

        resolve(ConsentRecorder::class)->record('privacy_notice', 'acknowledged', 'contact', null, $message->email, $ip);

        return $message;
    }
}
