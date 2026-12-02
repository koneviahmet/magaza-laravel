<?php

declare(strict_types=1);

namespace App\Domain\Legal\Actions;

use App\Domain\Cart\Enums\CartStatus;
use App\Domain\Cart\Models\Cart;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Content\Models\ContactMessage;
use App\Settings\LegalSettings;

/**
 * Periyodik imha (saklama-imha politikası). Süreler panelden (Ayarlar → Yasal) — hukukçu ile kesinleştirilir.
 * Siparişler ve sözleşme kopyaları SİLİNMEZ (vergi/ticari defter yükümlülükleri); rıza kayıtları ispat için saklanır.
 * Her çalıştırma denetim kaydına (activity: retention) yazılır.
 *
 * @return array<string, int>
 */
final class RetentionActions
{
    /** @return array<string, int> */
    public function run(): array
    {
        $s = resolve(LegalSettings::class);

        $counts = [
            'contact_messages' => ContactMessage::query()->where('created_at', '<', now()->subDays($s->retention_contact_messages_days))->delete(),
            // Siparişe dönüşmemiş ödeme oturumları (şifreli adres içerir).
            'checkout_sessions' => CheckoutSession::query()->whereNull('order_id')->where('updated_at', '<', now()->subDays($s->retention_checkout_sessions_days))->delete(),
            // Terk edilmiş/birleştirilmiş sepetler (dönüşenler siparişe bağlı kalır).
            'carts' => Cart::query()->whereIn('status', [CartStatus::Active, CartStatus::Abandoned, CartStatus::Merged])
                ->where('last_activity_at', '<', now()->subDays($s->retention_abandoned_carts_days))->delete(),
        ];

        activity('retention')->withProperties($counts)->log('Periyodik imha çalıştı');

        return $counts;
    }
}
