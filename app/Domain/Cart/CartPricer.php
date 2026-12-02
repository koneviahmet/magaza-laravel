<?php

declare(strict_types=1);

namespace App\Domain\Cart;

use App\Domain\Cart\Data\CartLine;
use App\Domain\Cart\Data\CartTotals;
use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Models\Order;
use App\Domain\Promotion\Engine\PromoContext;
use App\Domain\Promotion\Engine\PromoLine;
use App\Domain\Promotion\Engine\PromoResult;
use App\Domain\Promotion\Engine\PromotionEngine;
use App\Domain\Promotion\Enums\ActionType;
use App\Domain\Promotion\PromotionResolver;
use App\Domain\Shared\Tax\VatCalculator;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Shipping\Data\ShippingQuote;
use App\Settings\CheckoutSettings;

/**
 * Sepetin TEK fiyatlandırma noktası. Fiyatlar her seferinde güncel katalogdan hesaplanır.
 * Tutarlar KDV dahil (brüt); fiyatlar KDV hariç girildiyse brüte çevrilir. KDV satır bazında.
 * Kampanya/kupon indirimleri saf motorla (PromotionEngine) hesaplanır; KDV indirim düşülmüş tutar üzerinden.
 */
final class CartPricer
{
    public function price(Cart $cart, ?ShippingQuote $shipping = null, bool $giftWrap = false, ?Money $paymentFee = null, int $paymentFeeVatRate = 20): CartTotals
    {
        $currency = store()->currency();
        $items = $cart->items()->with(['variant.product.media', 'variant.product.categories:id', 'variant.optionValues.attribute'])->get();

        // 1) Satırlar: güncel katalog fiyatıyla (indirim öncesi).
        $raw = [];
        $promoLines = [];
        foreach ($items as $item) {
            /** @var CartItem $item */
            $variant = $item->variant;
            $product = $variant->product;
            $problems = [];

            if ($variant->trashed() || ! $variant->is_active || $product === null || ! $product->isPublished()) {
                $problems[] = __('Bu ürün artık satışta değil.');
            } elseif ($variant->track_stock && ! $variant->allow_backorder && $item->quantity > $variant->stock_quantity) {
                $problems[] = $variant->stock_quantity > 0
                    ? __('Stokta yalnızca :n adet var.', ['n' => $variant->stock_quantity])
                    : __('Bu ürün tükendi.');
            }

            $variant->setRelation('product', $product);
            $pricing = $variant->pricing();
            $unit = $pricing->gross();
            $rate = $product === null ? 0 : $product->vat_rate;
            $raw[] = ['item' => $item, 'variant' => $variant, 'product' => $product, 'pricing' => $pricing, 'unit' => $unit, 'rate' => $rate, 'problems' => $problems];

            if ($problems === []) { // ürünü olmayan satır zaten sorunlu
                $promoLines[] = new PromoLine(
                    key: $item->id,
                    productId: $product->id,
                    categoryIds: array_values($product->categories->pluck('id')->map(fn ($id): int => (int) $id)->all()),
                    brandId: $product->brand_id,
                    unitPrice: $unit->amount,
                    quantity: $item->quantity,
                    onSale: $pricing->isOnSale(),
                );
            }
        }

        // 2) Kampanyalar (tek fiyatlandırma noktası: sepet, ödeme özeti ve sipariş aynı sonucu alır).
        $shippingTotal = $shipping instanceof ShippingQuote ? $shipping->amount : Money::zero($currency);
        $promo = $this->promotions($cart, $promoLines, $shippingTotal->amount);
        $result = $promo['result'];

        $lines = [];
        $subtotal = Money::zero($currency);
        $breakdown = [];
        $count = 0;
        $weight = 0;

        foreach ($raw as ['item' => $item, 'variant' => $variant, 'product' => $product, 'pricing' => $pricing, 'unit' => $unit, 'rate' => $rate, 'problems' => $problems]) {
            $lineTotal = $unit->multiply($item->quantity);
            $discount = Money::of($result->lineDiscounts[$item->id] ?? 0, $currency);
            $net = $lineTotal->subtract($discount);

            $lines[] = new CartLine(
                item: $item,
                variant: $variant,
                quantity: $item->quantity,
                unitPrice: $unit,
                unitListPrice: $pricing->isOnSale() ? (store()->pricesIncludeVat() ? $pricing->list() : VatCalculator::grossFromNet($pricing->list(), $rate)) : null,
                lineTotal: $lineTotal,
                vatRate: $rate,
                vatAmount: VatCalculator::vatFromGross($net, $rate),
                problems: $problems,
                priceChanged: $item->unit_price_seen !== $pricing->effective()->amount,
                discount: $discount->isZero() ? null : $discount,
            );

            if ($problems === []) {
                $subtotal = $subtotal->add($lineTotal);
                $this->addVat($breakdown, $rate, $net);
                $count += $item->quantity;
                $weight += ($variant->getAttribute('weight_grams') ?? 0) * $item->quantity;
            }
        }

        $shippingDiscount = Money::of($result->shippingDiscount, $currency);
        $shippingNet = $shippingTotal->subtract($shippingDiscount);
        if ($shipping instanceof ShippingQuote && ! $shippingNet->isZero()) {
            $this->addVat($breakdown, $shipping->vatRate, $shippingNet);
        }

        $settings = resolve(CheckoutSettings::class);
        $giftWrapTotal = $giftWrap && $settings->gift_wrap_enabled ? Money::of($settings->gift_wrap_fee, $currency) : Money::zero($currency);
        if (! $giftWrapTotal->isZero()) {
            $this->addVat($breakdown, $settings->gift_wrap_vat_rate, $giftWrapTotal);
        }

        $paymentFee ??= Money::zero($currency);
        if (! $paymentFee->isZero()) {
            $this->addVat($breakdown, $paymentFeeVatRate, $paymentFee);
        }
        $discount = Money::of($result->total(), $currency);
        $grand = $subtotal->subtract($discount)->add($shippingTotal)->add($giftWrapTotal)->add($paymentFee);
        $vatTotal = Money::of(array_sum(array_column($breakdown, 'vat')), $currency);

        ksort($breakdown);

        return new CartTotals(
            lines: $lines,
            subtotal: $subtotal,
            discountTotal: $discount,
            shippingTotal: $shippingTotal,
            giftWrapTotal: $giftWrapTotal,
            paymentFeeTotal: $paymentFee,
            vatTotal: $vatTotal,
            grandTotal: $grand,
            vatBreakdown: array_values($breakdown),
            itemCount: $count,
            weightGrams: $weight,
            adjustments: array_map(fn (array $a): array => [
                'promotion_id' => $a['rule']->id,
                'label' => $a['rule']->label,
                'code' => $a['rule']->couponCode,
                'target' => $a['rule']->action === ActionType::FreeShipping ? 'shipping' : 'line',
                'amount' => Money::of($a['amount'], $currency),
            ], $result->applied),
            couponCode: $cart->coupon_code,
            couponMessage: $promo['message'],
            nextTier: $promo['next_tier'] !== null ? [...$promo['next_tier'], 'missing' => Money::of($promo['next_tier']['missing'], $currency)] : null,
        );
    }

    /**
     * @param  list<PromoLine>  $lines
     * @return array{result: PromoResult, message: string|null, next_tier: array{missing: int, percent: int, label: string}|null}
     */
    private function promotions(Cart $cart, array $lines, int $shipping): array
    {
        $customerId = $cart->customer_id;
        ['rules' => $rules, 'coupon_valid' => $valid] = resolve(PromotionResolver::class)->rules($cart->coupon_code, $customerId);

        $firstOrder = $customerId === null ? null
            : ! Order::query()->where('customer_id', $customerId)->where('status', '!=', OrderStatus::Cancelled)->exists();

        $engine = resolve(PromotionEngine::class);
        $context = new PromoContext($lines, $shipping, $firstOrder);
        $result = $engine->run($context, $rules);

        $message = null;
        if ($valid === false) {
            $message = __s('Kupon geçersiz veya süresi dolmuş.');
        } elseif ($valid === true && ($reason = $result->rejectionFor((string) $cart->coupon_code)) !== null) {
            $rule = collect($rules)->first(fn ($r): bool => $r->couponCode === $cart->coupon_code);
            $message = match ($reason) {
                PromotionEngine::MIN_SUBTOTAL => __s('Bu kupon :amount ve üzeri alışverişlerde geçerli.', ['amount' => Money::of((int) $rule?->minSubtotal, store()->currency())->format()]),
                PromotionEngine::MIN_QUANTITY => __s('Bu kupon için sepette en az :n uygun ürün olmalı.', ['n' => (int) $rule?->minQuantity]),
                PromotionEngine::NO_ITEMS => __s('Sepetinizde bu kuponun geçerli olduğu ürün yok.'),
                PromotionEngine::FIRST_ORDER => __s('Bu kupon yalnızca ilk siparişte geçerli.'),
                PromotionEngine::NOT_COMBINABLE => __s('Bu kupon sepetteki kampanyayla birlikte kullanılamıyor; size daha avantajlı olan indirim uygulandı.'),
                default => __s('Bu kupon sepetinize indirim sağlamıyor.'),
            };
        }

        return ['result' => $result, 'message' => $message, 'next_tier' => $engine->nextTier($context, $rules)];
    }

    /** @param array<int, array{rate: int, base: int, vat: int}> $breakdown */
    private function addVat(array &$breakdown, int $rate, Money $gross): void
    {
        $vat = VatCalculator::vatFromGross($gross, $rate)->amount;
        $breakdown[$rate] ??= ['rate' => $rate, 'base' => 0, 'vat' => 0];
        $breakdown[$rate]['base'] += $gross->amount - $vat;
        $breakdown[$rate]['vat'] += $vat;
    }
}
