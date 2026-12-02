<?php

declare(strict_types=1);

namespace App\Domain\Checkout;

use App\Domain\Cart\CartPricer;
use App\Domain\Cart\Data\CartTotals;
use App\Domain\Cart\Models\Cart;
use App\Domain\Checkout\Data\AddressData;
use App\Domain\Checkout\Exceptions\CheckoutException;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\PaymentManager;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Shipping\Data\ShippingQuote;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Domain\Shipping\ShippingQuoter;
use App\Settings\CheckoutSettings;
use App\Settings\CommerceSettings;

/**
 * Ödeme adımı: oturum açma, kargo seçenekleri ve fiyat teklifi (quote).
 */
final readonly class CheckoutService
{
    public const int SESSION_MINUTES = 120;

    public function __construct(
        private CartPricer $pricer,
        private ShippingQuoter $shipping,
    ) {}

    /** Sepet için açık oturumu döndürür ya da yenisini açar. */
    public function start(Cart $cart, ?string $existingId = null): CheckoutSession
    {
        if (! resolve(CommerceSettings::class)->guest_checkout && $cart->customer_id === null) {
            throw CheckoutException::guestCheckoutDisabled();
        }

        $totals = $this->pricer->price($cart);

        if ($totals->isEmpty()) {
            throw CheckoutException::emptyCart();
        }

        $session = $existingId !== null
            ? CheckoutSession::query()->whereKey($existingId)->where('cart_id', $cart->id)->whereNull('order_id')->first()
            : null;

        if ($session === null || $session->isExpired()) {
            $session = new CheckoutSession;
            $session->forceFill(['cart_id' => $cart->id, 'customer_id' => $cart->customer_id]);
        }

        $session->forceFill(['expires_at' => now()->addMinutes(self::SESSION_MINUTES)])->save();

        return $session;
    }

    /** @return list<ShippingQuote> */
    public function shippingOptions(Cart $cart, ?int $provinceId): array
    {
        $totals = $this->pricer->price($cart);

        return $this->shipping->available($totals->subtotal, $totals->weightGrams, $provinceId);
    }

    /** Seçilen kargo + hediye paketiyle tam toplam. Kargo seçilemezse null kargo ile döner. */
    public function quote(Cart $cart, ?int $shippingMethodId, ?int $provinceId, bool $giftWrap = false, ?PaymentMethod $payment = null): CartTotals
    {
        $base = $this->pricer->price($cart);
        $quote = null;

        if ($shippingMethodId !== null) {
            $method = ShippingMethod::query()->find($shippingMethodId);
            $quote = $method ? $this->shipping->quote($method, $base->subtotal, $base->weightGrams, $provinceId) : null;
        }

        $manager = resolve(PaymentManager::class);
        $fee = $payment instanceof PaymentMethod ? $manager->fee($payment) : null;

        return $this->pricer->price($cart, $quote, $giftWrap, $fee, $payment instanceof PaymentMethod ? $manager->feeVatRate() : 20);
    }

    /**
     * @return list<PaymentMethod>
     */
    public function paymentMethods(Cart $cart, ?int $shippingMethodId): array
    {
        $base = $this->pricer->price($cart);

        return resolve(PaymentManager::class)->availableMethods($base->subtotal, $shippingMethodId ? ShippingMethod::query()->find($shippingMethodId) : null);
    }

    public function shippingQuote(Cart $cart, int $methodId, ?int $provinceId): ShippingQuote
    {
        $base = $this->pricer->price($cart);
        $method = ShippingMethod::query()->find($methodId);
        $quote = $method ? $this->shipping->quote($method, $base->subtotal, $base->weightGrams, $provinceId) : null;

        return $quote ?? throw CheckoutException::shippingUnavailable();
    }

    /** Müşteri bilgilerini oturuma yazar (adresler şifreli saklanır). */
    public function saveDetails(CheckoutSession $session, string $email, string $phone, AddressData $shipping, ?AddressData $billing, int $shippingMethodId, bool $giftWrap, ?string $giftMessage, ?string $note, string $quoteHash, PaymentMethod $payment): void
    {
        $session->forceFill([
            'payment_method' => $payment->value,
            'email' => mb_strtolower(trim($email)),
            'phone' => $phone,
            'shipping_address' => $shipping->toArray(),
            'billing_address' => $billing?->toArray(),
            'shipping_method_id' => $shippingMethodId,
            'gift_wrap' => $giftWrap && resolve(CheckoutSettings::class)->gift_wrap_enabled,
            'gift_message' => $giftWrap ? $giftMessage : null,
            'customer_note' => resolve(CheckoutSettings::class)->order_note_enabled ? $note : null,
            'quote_hash' => $quoteHash,
            'step' => 'review',
        ])->save();
    }

    public function assertMinimum(CartTotals $totals): void
    {
        $min = resolve(CheckoutSettings::class)->min_order_amount;

        if ($min > 0 && $totals->subtotal->lessThan(Money::of($min, store()->currency()))) {
            throw CheckoutException::minimumOrder(Money::of($min, store()->currency())->format());
        }
    }
}
