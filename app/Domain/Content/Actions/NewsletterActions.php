<?php

declare(strict_types=1);

namespace App\Domain\Content\Actions;

use App\Domain\Content\Models\NewsletterSubscriber;
use App\Domain\Content\Notifications\ConfirmNewsletterSubscription;
use App\Domain\Legal\Actions\ConsentRecorder;

/**
 * Bülten: çift onay (e-postadaki imzalı bağlantıyla). Yanıt her durumda aynıdır — e-postanın listede olup olmadığı sızmaz.
 * Ticari ileti izni İYS'ye bildirilmelidir (Faz 13).
 */
final class NewsletterActions
{
    public function subscribe(string $email, ?int $customerId, string $source, ?string $ip): void
    {
        $email = mb_strtolower(trim($email));
        $subscriber = NewsletterSubscriber::query()->where('email', $email)->first() ?? (new NewsletterSubscriber)->forceFill(['email' => $email]);

        if ($subscriber->exists && $subscriber->status === 'confirmed') {
            return; // zaten abone — sessizce aynı yanıt
        }

        $subscriber->forceFill([
            'customer_id' => $subscriber->getAttribute('customer_id') ?? $customerId,
            'source' => mb_substr($source, 0, 24),
            'status' => 'pending',
            'unsubscribed_at' => null,
            'ip_hash' => $ip !== null ? hash('sha256', $ip.config('app.key')) : null,
        ])->save();

        $subscriber->notify(new ConfirmNewsletterSubscription);
    }

    public function confirm(NewsletterSubscriber $subscriber): void
    {
        if ($subscriber->status !== 'confirmed') {
            $subscriber->forceFill(['status' => 'confirmed', 'confirmed_at' => now(), 'unsubscribed_at' => null])->save();
            // İzin, e-postadaki onay bağlantısıyla verildi (çift onay) — İYS'ye bildirilecek.
            resolve(ConsentRecorder::class)->record('commercial_email', 'granted', 'newsletter', $subscriber->getAttribute('customer_id'), $subscriber->email, request()->ip());
        }
    }

    public function unsubscribe(NewsletterSubscriber $subscriber): void
    {
        if ($subscriber->status !== 'unsubscribed') {
            $subscriber->forceFill(['status' => 'unsubscribed', 'unsubscribed_at' => now()])->save();
            resolve(ConsentRecorder::class)->record('commercial_email', 'withdrawn', 'newsletter', $subscriber->getAttribute('customer_id'), $subscriber->email, request()->ip());
        }
    }
}
