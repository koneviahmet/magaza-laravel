<?php

declare(strict_types=1);

namespace App\Domain\Notification\Actions;

use App\Domain\Cart\Enums\CartStatus;
use App\Domain\Cart\Models\Cart;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Content\Models\NewsletterSubscriber;
use App\Domain\Customer\Models\Customer;
use App\Domain\Notification\Notifications\AbandonedCartReminder;
use App\Settings\NotificationSettings;
use Illuminate\Support\Facades\Notification;

/**
 * Terk edilmiş sepet hatırlatması (zamanlanmış). Yalnızca ticari ileti izni olan alıcılara (K-063):
 * üye → hesapta izin; misafir → bültene onaylı abone. Sepet başına tek hatırlatma.
 */
final class AbandonedCartActions
{
    public function sendDue(): int
    {
        $settings = resolve(NotificationSettings::class);
        if (! $settings->abandoned_cart_enabled) {
            return 0;
        }

        $sent = 0;
        $from = now()->subHours(48);
        $to = now()->subHours(max(1, $settings->abandoned_cart_delay_hours));

        Cart::query()->where('status', CartStatus::Active)->whereNull('reminded_at')
            ->whereBetween('last_activity_at', [$from, $to])->whereHas('items')
            ->chunkById(100, function ($carts) use (&$sent): void {
                foreach ($carts as $cart) {
                    $email = $this->consentedEmail($cart);
                    if ($email === null) {
                        continue;
                    }
                    if (Cart::query()->whereKey($cart->id)->whereNull('reminded_at')->update(['reminded_at' => now()]) === 1) {
                        Notification::route('mail', $email)->notify(new AbandonedCartReminder($cart));
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    private function consentedEmail(Cart $cart): ?string
    {
        if ($cart->customer_id !== null) {
            $customer = Customer::query()->find($cart->customer_id);

            return $customer?->marketing_opt_in_at !== null && $customer->status->canLogIn() ? $customer->email : null;
        }

        $email = CheckoutSession::query()->where('cart_id', $cart->id)->whereNotNull('email')->latest('updated_at')->value('email');
        if (! is_string($email)) {
            return null;
        }

        return NewsletterSubscriber::query()->where('email', $email)->where('status', 'confirmed')->exists() ? $email : null;
    }
}
