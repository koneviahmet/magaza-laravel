<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Domain\Cart\CartResolver;
use App\Domain\Cart\Models\Cart;
use App\Domain\Checkout\Actions\PlaceOrderAction;
use App\Domain\Checkout\CheckoutService;
use App\Domain\Checkout\Data\AddressData;
use App\Domain\Checkout\Exceptions\CheckoutException;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Customer\Actions\SaveAddressAction;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\CustomerAddress;
use App\Domain\Order\Actions\RenderOrderAgreementsAction;
use App\Domain\Payment\Actions\InitiatePaymentAction;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Exceptions\PaymentException;
use App\Domain\Payment\PaymentManager;
use App\Domain\Shared\Models\Province;
use App\Domain\Shipping\Data\ShippingQuote;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\CheckoutRequest;
use App\Settings\CheckoutSettings;
use App\Settings\CommerceSettings;
use App\Settings\PaymentSettings;
use App\View\Data\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Tek sayfa ödeme adımı. Sayfa yüklenince checkout oturumu açılır; form gönderilince
 * bilgiler kaydedilir, toplamlar sunucuda yeniden hesaplanır ve sipariş oluşturulur.
 */
class CheckoutController extends Controller
{
    public function show(Request $request, CartResolver $carts, CheckoutService $checkout): View|RedirectResponse
    {
        $cart = $carts->current();

        if (! $cart instanceof Cart) {
            return to_route('store.cart');
        }

        $customer = $request->user('customer');
        if (! $customer instanceof Customer && ! resolve(CommerceSettings::class)->guest_checkout) {
            return redirect()->guest(route('login'))->with('status', __('Siparişi tamamlamak için giriş yapın veya üye olun.'));
        }

        // Üye: ilk açılışta form varsayılan adresle dolar (old() üzerinden; yalnızca bu istekte).
        if ($customer instanceof Customer && ! $request->session()->hasOldInput()) {
            $address = $customer->defaultAddress();
            $request->session()->now('_old_input', array_filter([
                'email' => $customer->email,
                'phone' => $address instanceof CustomerAddress ? $address->phone : $customer->phone,
                'shipping' => $address?->toCheckoutInput() ?? ['first_name' => $customer->first_name, 'last_name' => $customer->last_name],
            ]));
        }

        try {
            $session = $checkout->start($cart, $request->session()->get('checkout_id'));
        } catch (CheckoutException $e) {
            return to_route('store.cart')->with('cart_error', $e->getMessage());
        }

        $request->session()->put('checkout_id', $session->id);

        $provinceId = (int) old('shipping.province_id', '0') ?: null;
        $options = $checkout->shippingOptions($cart, $provinceId);
        $methodId = (int) old('shipping_method_id', (string) ($options[0]->method->id ?? 0)) ?: null;
        $paymentMethods = $checkout->paymentMethods($cart, $methodId);
        $oldMethod = old('payment_method');
        $payment = PaymentMethod::tryFrom(is_string($oldMethod) ? $oldMethod : ($paymentMethods[0]->value ?? ''));
        $payment = in_array($payment, $paymentMethods, true) ? $payment : ($paymentMethods[0] ?? null);
        $totals = $checkout->quote($cart, $methodId, $provinceId, (bool) old('gift_wrap'), $payment);

        if ($totals->hasProblems()) {
            return to_route('store.cart')->with('cart_error', __('Sepetinizdeki bazı ürünler artık satın alınamıyor.'));
        }

        $seo = Seo::make(__('Ödeme'));
        $seo->noindex = true;

        return view('theme::pages.checkout', [
            'checkoutId' => $session->id,
            'totals' => $totals,
            'shippingOptions' => $options,
            'selectedShipping' => $methodId,
            'paymentMethods' => $this->paymentOptions($paymentMethods),
            'selectedPayment' => $payment?->value,
            'provinces' => Province::options(),
            'settings' => resolve(CheckoutSettings::class),
            'canSaveAddress' => $customer instanceof Customer,
            'seo' => $seo,
        ]);
    }

    /** Kargo seçeneklerini ve toplamı il/kargo/hediye paketine göre yeniden hesaplar (JSON; yalnızca gösterim). */
    public function quote(Request $request, CartResolver $carts, CheckoutService $checkout, RenderOrderAgreementsAction $agreements): JsonResponse
    {
        $cart = $carts->current() ?? abort(404);
        $provinceId = $request->integer('province_id') ?: null;
        $options = $checkout->shippingOptions($cart, $provinceId);
        $ids = array_map(fn (ShippingQuote $o) => $o->method->id, $options);
        $methodId = in_array($request->integer('shipping_method_id'), $ids, true) ? $request->integer('shipping_method_id') : ($ids[0] ?? null);
        $paymentMethods = $checkout->paymentMethods($cart, $methodId);
        $payment = PaymentMethod::tryFrom((string) $request->input('payment_method'));
        $payment = in_array($payment, $paymentMethods, true) ? $payment : ($paymentMethods[0] ?? null);
        $totals = $checkout->quote($cart, $methodId, $provinceId, $request->boolean('gift_wrap'), $payment);

        return response()->json([
            'payment_methods' => $this->paymentOptions($paymentMethods),
            'payment_method' => $payment?->value,
            'payment_fee' => $totals->paymentFeeTotal->isZero() ? null : $totals->paymentFeeTotal->format(),
            'shipping_options' => array_map(fn (ShippingQuote $o): array => [
                'id' => $o->method->id,
                'name' => $o->method->getTranslation('name', app()->getLocale()),
                'price' => $o->isFree ? __('Ücretsiz') : $o->amount->format(),
                'estimate' => $o->method->estimateLabel(),
            ], $options),
            'shipping_method_id' => $methodId,
            'subtotal' => $totals->subtotal->format(),
            'discounts' => $totals->discountRows(),
            'shipping' => $methodId === null ? '—' : ($totals->shippingTotal->isZero() ? __('Ücretsiz') : $totals->shippingTotal->format()),
            'gift_wrap' => $totals->giftWrapTotal->isZero() ? null : $totals->giftWrapTotal->format(),
            'vat' => $totals->vatTotal->format(),
            'total' => $totals->grandTotal->format(),
            'quote' => $totals->quoteHash(),
        ]);
    }

    /** Sözleşme önizlemesi (girilen bilgilerle; sipariş anında aynı fonksiyonla kaydedilir). */
    public function agreement(Request $request, CartResolver $carts, CheckoutService $checkout, RenderOrderAgreementsAction $agreements, string $type): View
    {
        abort_unless(in_array($type, RenderOrderAgreementsAction::TYPES, true), 404);
        $cart = $carts->current() ?? abort(404);
        $shipping = $request->array('shipping');
        $provinceId = (int) ($shipping['province_id'] ?? 0) ?: null;
        $methodId = $request->integer('shipping_method_id') ?: null;
        $totals = $checkout->quote($cart, $methodId, $provinceId, $request->boolean('gift_wrap'));

        $address = new AddressData(
            firstName: mb_substr((string) ($shipping['first_name'] ?? ''), 0, 80),
            lastName: mb_substr((string) ($shipping['last_name'] ?? ''), 0, 80),
            phone: mb_substr((string) $request->input('phone', ''), 0, 20),
            provinceId: (int) $provinceId,
            provinceName: (string) ($provinceId ? Province::query()->whereKey($provinceId)->value('name') : ''),
            districtName: mb_substr((string) ($shipping['district'] ?? ''), 0, 64),
            neighbourhoodName: null,
            addressLine: mb_substr((string) ($shipping['address_line'] ?? ''), 0, 500),
            postalCode: null,
        );

        $doc = collect($agreements->handle($totals, $address, null, mb_substr((string) $request->input('email', ''), 0, 190)))->firstWhere('type', $type);

        return view('theme::partials.agreement', ['title' => $doc['title'], 'html' => $doc['html']]);
    }

    public function place(CheckoutRequest $request, CartResolver $carts, CheckoutService $checkout, PlaceOrderAction $place, InitiatePaymentAction $initiate): RedirectResponse
    {
        $cart = $carts->current();
        $sessionId = (string) $request->validated('checkout');

        if (! $cart instanceof Cart || $request->session()->get('checkout_id') !== $sessionId
            || ! CheckoutSession::query()->whereKey($sessionId)->where('cart_id', $cart->id)->exists()) {
            return to_route('store.cart')->with('cart_error', __('Ödeme oturumu bulunamadı. Lütfen tekrar deneyin.'));
        }

        $data = $request->validated();
        $shipping = AddressData::fromArray($data['shipping']);
        // Fatura adresi farklı değilse teslimat adresi (ve formdaki bireysel/kurumsal fatura bilgisi) kullanılır.
        $billing = $request->boolean('billing_different') ? AddressData::fromArray($data['billing']) : $shipping;

        try {
            $session = CheckoutSession::query()->findOrFail($sessionId);
            $checkout->shippingQuote($cart, (int) $data['shipping_method_id'], $shipping->provinceId);
            $checkout->saveDetails($session, $data['email'], (string) ($data['phone'] ?? $shipping->phone), $shipping, $billing,
                (int) $data['shipping_method_id'], (bool) ($data['gift_wrap'] ?? false), $data['gift_message'] ?? null, $data['customer_note'] ?? null, $data['quote'],
                PaymentMethod::from((string) $data['payment_method']));

            $result = $place->handle($sessionId, $data['quote'], $request->ip(), $request->userAgent());
        } catch (CheckoutException $e) {
            return back()->withInput()->with('checkout_error', $e->getMessage());
        }

        $request->session()->forget('checkout_id');
        $carts->forget();

        // Üye isterse teslimat adresini adres defterine kaydet (aynısı varsa eklenmez).
        $customer = $request->user('customer');
        if ($customer instanceof Customer && $request->boolean('save_address')) {
            $this->rememberAddress($customer, $shipping);
        }

        $order = $result['order'];
        if ($result['access_token'] !== null) {
            $request->session()->put("order_access.{$order->number}", $result['access_token']);
        }

        $token = $result['access_token'] ?? $request->session()->get("order_access.{$order->number}");

        // Kartla ödemede müşteri sağlayıcının güvenli ödeme sayfasına gider (3D Secure orada).
        if ($order->payment_method === PaymentMethod::Card->value && $result['access_token'] !== null) {
            try {
                return redirect()->away((string) $initiate->handle($order)['result']->redirectUrl);
            } catch (PaymentException $e) {
                return to_route('store.order', [$order->number, 't' => $token])->with('checkout_error', $e->getMessage());
            }
        }

        return to_route('store.order', [$order->number, 't' => $token]);
    }

    private function rememberAddress(Customer $customer, AddressData $address): void
    {
        $exists = $customer->addresses()->where('province_id', $address->provinceId)->where('district', $address->districtName)
            ->where('address_line', $address->addressLine)->where('first_name', $address->firstName)->exists();

        if (! $exists) {
            try {
                resolve(SaveAddressAction::class)->handle($customer, $address, null, false);
            } catch (\DomainException) {
                // adres sınırı doldu — sipariş etkilenmez
            }
        }
    }

    /**
     * @param  list<PaymentMethod>  $methods
     * @return list<array{value: string, label: string, fee: string|null, hint: string}>
     */
    private function paymentOptions(array $methods): array
    {
        $manager = resolve(PaymentManager::class);

        return array_map(fn (PaymentMethod $m): array => [
            'value' => $m->value,
            'label' => $m->getLabel(),
            'fee' => $manager->fee($m)->isZero() ? null : '+'.$manager->fee($m)->format(),
            'hint' => match ($m) {
                PaymentMethod::Card => __('3D Secure ile güvenli ödeme sayfasında'),
                PaymentMethod::BankTransfer => __('Banka bilgileri sipariş sonrası gösterilir; ürünler :h saat ayrılır', ['h' => resolve(PaymentSettings::class)->bank_transfer_hold_hours]),
                PaymentMethod::CashOnDelivery => __('Teslimatta nakit veya kartla'),
            },
        ], $methods);
    }
}
