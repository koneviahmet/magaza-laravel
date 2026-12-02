<?php

declare(strict_types=1);

namespace App\Domain\Checkout\Actions;

use App\Domain\Cart\CartPricer;
use App\Domain\Cart\Data\CartLine;
use App\Domain\Cart\Enums\CartStatus;
use App\Domain\Cart\Models\Cart;
use App\Domain\Catalog\Actions\RecordStockMovementAction;
use App\Domain\Catalog\Enums\StockMovementType;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\CheckoutService;
use App\Domain\Checkout\Data\AddressData;
use App\Domain\Checkout\Exceptions\CheckoutException;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Order\Actions\GenerateOrderNumberAction;
use App\Domain\Order\Actions\RenderOrderAgreementsAction;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Events\OrderPlaced;
use App\Domain\Order\Models\Order;
use App\Domain\Order\Models\OrderAddress;
use App\Domain\Payment\Enums\PaymentAttemptStatus;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\PaymentManager;
use App\Domain\Payment\Support\PaymentReferenceGenerator;
use App\Domain\Promotion\Actions\PromotionUsageActions;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Settings\CheckoutSettings;
use App\Settings\PaymentSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sipariş oluşturur. Kilit sırası sabittir (deadlock önleme):
 * checkout oturumu → sepet → varyantlar (id artan) → sipariş sayacı.
 * Aynı oturumla ikinci çağrı aynı siparişi döndürür (idempotent).
 * Fiyat istemciden alınmaz; sunucuda yeniden hesaplanır ve onaylanan tutarla karşılaştırılır.
 */
final readonly class PlaceOrderAction
{
    public function __construct(
        private CheckoutService $checkout,
        private CartPricer $pricer,
        private GenerateOrderNumberAction $numbers,
        private RenderOrderAgreementsAction $agreements,
        private RecordStockMovementAction $stock,
    ) {}

    /**
     * @return array{order: Order, access_token: string|null} access_token yalnızca ilk oluşturmada (misafir bağlantısı için)
     */
    public function handle(string $checkoutSessionId, string $acceptedQuoteHash, ?string $ip = null, ?string $userAgent = null): array
    {
        return DB::transaction(function () use ($checkoutSessionId, $acceptedQuoteHash, $ip, $userAgent): array {
            /** @var CheckoutSession $session */
            $session = CheckoutSession::query()->whereKey($checkoutSessionId)->lockForUpdate()->firstOrFail();

            if ($session->order_id !== null) {
                return ['order' => Order::query()->findOrFail($session->order_id), 'access_token' => null];
            }

            if ($session->isExpired()) {
                throw CheckoutException::expired();
            }

            /** @var Cart $cart */
            $cart = Cart::query()->whereKey($session->cart_id)->lockForUpdate()->firstOrFail();
            if ($cart->status !== CartStatus::Active) {
                throw CheckoutException::expired();
            }

            $shippingAddress = AddressData::fromStored((array) $session->shipping_address);
            $billingAddress = $session->billing_address ? AddressData::fromStored((array) $session->billing_address) : null;
            $method = ShippingMethod::query()->findOrFail($session->shipping_method_id);
            $quote = $this->checkout->shippingQuote($cart, $method->id, $shippingAddress->provinceId);
            $paymentMethod = PaymentMethod::from((string) $session->getAttribute('payment_method'));
            $manager = resolve(PaymentManager::class);
            if (! in_array($paymentMethod, $this->checkout->paymentMethods($cart, $method->id), true)) {
                throw CheckoutException::paymentUnavailable();
            }
            $totals = $this->pricer->price($cart, $quote, (bool) $session->gift_wrap, $manager->fee($paymentMethod), $manager->feeVatRate());

            if ($totals->isEmpty()) {
                throw CheckoutException::emptyCart();
            }
            if ($totals->hasProblems()) {
                throw CheckoutException::cartHasProblems();
            }
            if (! hash_equals($totals->quoteHash(), $acceptedQuoteHash)) {
                throw CheckoutException::quoteChanged();
            }
            $this->checkout->assertMinimum($totals);

            // Stok: varyantlar id artan sırada kilitlenir.
            $lines = collect($totals->lines)->sortBy(fn (CartLine $l): int => $l->variant->id)->values();
            $locked = ProductVariant::query()->whereKey($lines->map(fn (CartLine $l): int => $l->variant->id)->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($lines as $line) {
                $v = $locked[$line->variant->id];
                if ($v->track_stock && ! $v->allow_backorder && $v->stock_quantity < $line->quantity) {
                    throw CheckoutException::insufficientStock((string) $line->variant->product?->getTranslation('name', app()->getLocale()));
                }
            }

            $number = $this->numbers->handle();
            $token = Str::random(48);
            $isCod = $paymentMethod === PaymentMethod::CashOnDelivery;
            $reservedUntil = match ($paymentMethod) {
                PaymentMethod::Card => now()->addMinutes(resolve(CheckoutSettings::class)->reservation_minutes),
                PaymentMethod::BankTransfer => now()->addHours(resolve(PaymentSettings::class)->bank_transfer_hold_hours),
                PaymentMethod::CashOnDelivery => null, // kapıda ödemede stok doğrudan taahhüt edilir
            };
            $initialStatus = $isCod ? OrderStatus::Confirmed : OrderStatus::PendingPayment;
            $initialPaymentStatus = match ($paymentMethod) {
                PaymentMethod::Card => PaymentStatus::Pending,
                PaymentMethod::BankTransfer => PaymentStatus::AwaitingTransfer,
                PaymentMethod::CashOnDelivery => PaymentStatus::CodPending,
            };

            $order = new Order;
            $order->forceFill([
                'number' => $number,
                'customer_id' => $cart->customer_id,
                'checkout_session_id' => $session->id,
                'access_token_hash' => hash('sha256', $token),
                'status' => $initialStatus,
                'payment_status' => $initialPaymentStatus,
                'payment_method' => $paymentMethod->value,
                'currency' => store()->currency()->value,
                'subtotal' => $totals->subtotal,
                'discount_total' => $totals->discountTotal,
                'shipping_total' => $totals->shippingTotal,
                'payment_fee_total' => $totals->paymentFeeTotal,
                'gift_wrap_total' => $totals->giftWrapTotal,
                'vat_total' => $totals->vatTotal,
                'grand_total' => $totals->grandTotal,
                'vat_breakdown' => $totals->vatBreakdown,
                'prices_include_vat' => store()->pricesIncludeVat(),
                'email' => (string) $session->getAttribute('email'),
                'phone' => (string) $session->getAttribute('phone'),
                'customer_name' => $shippingAddress->fullName(),
                'customer_note' => $session->getAttribute('customer_note'),
                'gift_wrap' => (bool) $session->getAttribute('gift_wrap'),
                'gift_message' => $session->getAttribute('gift_message'),
                'shipping_method_id' => $method->id,
                'shipping_method_snapshot' => [
                    'name' => $method->getTranslation('name', app()->getLocale()),
                    'carrier' => $method->carrier,
                    'calculator' => $method->calculator->value,
                    'config' => $method->config,
                    'estimate' => $method->estimateLabel(),
                    'free' => $quote->isFree,
                ],
                'locale' => app()->getLocale(),
                'ip_address' => $ip,
                'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 512) : null,
                'reserved_until' => $reservedUntil,
                'placed_at' => now(),
                'confirmed_at' => $isCod ? now() : null,
            ])->save();

            foreach ($lines as $line) {
                $variant = $line->variant;
                $product = $variant->product;
                $name = (string) $product?->getTranslation('name', app()->getLocale());

                $order->items()->forceCreate([
                    'product_id' => $product?->id,
                    'product_variant_id' => $variant->id,
                    'sku' => $variant->sku,
                    'name' => $name,
                    'variant_label' => $variant->optionValues->isNotEmpty() ? $variant->optionLabel() : null,
                    'options' => $variant->optionValues->isNotEmpty() ? $variant->optionValues->mapWithKeys(fn ($o): array => [
                        (string) $o->attribute?->getTranslation('name', app()->getLocale()) => (string) $o->getTranslation('value', app()->getLocale()),
                    ])->all() : null,
                    'image_url' => $product?->getFirstMediaUrl('gallery'),
                    'quantity' => $line->quantity,
                    'unit_price' => $line->unitPrice,
                    'unit_list_price' => $line->unitListPrice,
                    'discount_amount' => $line->discount ?? Money::zero(store()->currency()),
                    'line_total' => $line->lineTotal,
                    'vat_rate' => $line->vatRate,
                    'vat_amount' => $line->vatAmount,
                    'weight_grams' => $variant->getAttribute('weight_grams'),
                ]);

                // Stok sipariş anında düşülür; rezervasyon süresi dolarsa iade edilir.
                $this->stock->handle($locked[$variant->id], -$line->quantity, StockMovementType::Sale, 'Sipariş '.$number.($isCod ? '' : ' (ödeme bekleniyor)'), reference: $order);
                $order->reservations()->forceCreate([
                    'product_variant_id' => $variant->id,
                    'quantity' => $line->quantity,
                    'status' => $isCod ? 'committed' : 'active',
                    'expires_at' => $reservedUntil ?? now(),
                ]);
            }

            foreach (['shipping' => $shippingAddress, 'billing' => $billingAddress ?? $shippingAddress] as $type => $a) {
                (new OrderAddress)->forceFill([
                    'order_id' => $order->id,
                    'type' => $type,
                    'first_name' => $a->firstName,
                    'last_name' => $a->lastName,
                    'phone' => $a->phone,
                    'province_id' => $a->provinceId,
                    'province_name' => $a->provinceName,
                    'district_name' => $a->districtName,
                    'neighbourhood_name' => $a->neighbourhoodName,
                    'address_line' => $a->addressLine,
                    'postal_code' => $a->postalCode,
                    'billing_type' => $type === 'billing' ? $a->billingType : null,
                    'identity_number' => $type === 'billing' ? $a->identityNumber : null,
                    'company_name' => $type === 'billing' ? $a->companyName : null,
                    'tax_number' => $type === 'billing' ? $a->taxNumber : null,
                    'tax_office' => $type === 'billing' ? $a->taxOffice : null,
                ])->save();
            }

            foreach ($this->agreements->handle($totals, $shippingAddress, $billingAddress, (string) $session->getAttribute('email'), $number, (string) $method->getTranslation('name', app()->getLocale()), $paymentMethod->getLabel()) as $doc) {
                $order->agreements()->forceCreate([
                    'type' => $doc['type'],
                    'legal_document_version_id' => $doc['version_id'],
                    'title' => $doc['title'],
                    'content_html' => $doc['html'],
                    'content_hash' => $doc['hash'],
                    'accepted_at' => now(),
                    'ip_address' => $ip,
                    'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 512) : null,
                ]);
            }

            // Kampanya/kupon kullanımı: limitler kilit altında kontrol edilir, sayaçlar artar, indirim kopyası yazılır.
            resolve(PromotionUsageActions::class)->reserve($order, $totals, (string) $session->getAttribute('email'));

            // Çevrim dışı yöntemlerde ödeme kaydı sipariş anında açılır (yönetici onaylar / kapıda tahsil).
            if ($paymentMethod !== PaymentMethod::Card) {
                (new Payment)->forceFill([
                    'order_id' => $order->id,
                    'gateway' => $paymentMethod->value,
                    'method' => $paymentMethod,
                    'status' => PaymentAttemptStatus::Pending,
                    'reference' => PaymentReferenceGenerator::for($order, 1),
                    'amount' => $totals->grandTotal,
                    'currency' => store()->currency()->value,
                ])->save();
            }

            $order->statusHistory()->forceCreate([
                'from_status' => null,
                'to_status' => $initialStatus->value,
                'actor_type' => 'customer',
                'actor_id' => $cart->customer_id,
            ]);

            $session->forceFill(['order_id' => $order->id])->save();
            $cart->forceFill(['status' => CartStatus::Converted, 'converted_order_id' => $order->id])->save();

            DB::afterCommit(fn () => event(new OrderPlaced($order)));

            return ['order' => $order, 'access_token' => $token];
        }, attempts: 3);
    }
}
