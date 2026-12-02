<?php

declare(strict_types=1);

namespace App\Domain\Payment\Drivers\Iyzico;

use App\Domain\Order\Models\Order;
use App\Domain\Order\Models\OrderAddress;
use App\Domain\Order\Models\OrderItem;
use App\Domain\Payment\Contracts\PaymentGateway;
use App\Domain\Payment\Contracts\RefundsPayments;
use App\Domain\Payment\Data\GatewayResult;
use App\Domain\Payment\Data\InitiationResult;
use App\Domain\Payment\Data\RefundResult;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Exceptions\PaymentException;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Support\PayloadRedactor;
use App\Domain\Shared\ValueObjects\Money;
use App\Settings\PaymentSettings;
use Illuminate\Http\Request;
use Iyzipay\Model\Address;
use Iyzipay\Model\BasketItem;
use Iyzipay\Model\BasketItemType;
use Iyzipay\Model\Buyer;
use Iyzipay\Model\Locale;
use Iyzipay\Model\PaymentGroup;
use Iyzipay\Request\CreateCheckoutFormInitializeRequest;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * iyzico Ödeme Formu (Checkout Form). Akış (iyzico dokümanı):
 * 1) initialize → paymentPageUrl'e yönlendir (kart + 3D Secure iyzico'da)
 * 2) iyzico callbackUrl'e `token` POST eder → token ile SUNUCUDAN sonuç sorgulanır (POST gövdesine güvenilmez)
 * 3) Yanıt imzası doğrulanır: HMAC-SHA256(secret, paymentStatus:paymentId:currency:basketId:conversationId:paidPrice:price:token), hex
 *
 * Sandbox'ta teyit edilecekler: paymentStatus değerleri ("SUCCESS" varsayıldı), TCKN alınmadığında kimlik no.
 */
final readonly class IyzicoGateway implements PaymentGateway, RefundsPayments
{
    public function __construct(private IyzicoClient $client, private bool $sandbox) {}

    public function code(): string
    {
        return 'iyzico';
    }

    public function method(): PaymentMethod
    {
        return PaymentMethod::Card;
    }

    public function isLive(): bool
    {
        return ! $this->sandbox;
    }

    /** Tutar bazlı iade (iyzico SDK AmountBaseRefund, paymentId ile). Başarı: status=success. */
    public function refund(Payment $payment, Money $amount, string $reference): RefundResult
    {
        if (blank($payment->getAttribute('provider_payment_id'))) {
            return new RefundResult(false, error: 'iyzico ödeme numarası kayıtlı değil.');
        }

        $request = ['paymentId' => (string) $payment->getAttribute('provider_payment_id'), 'price' => self::decimal($amount), 'conversationId' => $reference];
        $r = $this->client->refund($request['paymentId'], $request['price'], (string) (request()->ip() ?? '127.0.0.1'), $reference);
        $ok = ($r['status'] ?? null) === 'success';

        return new RefundResult(
            succeeded: $ok,
            providerRefundId: $ok ? $reference : null,
            error: $ok ? null : trim(($r['errorCode'] ?? '').' '.($r['errorMessage'] ?? 'bilinmeyen hata')),
            request: $request,
            response: PayloadRedactor::redact($r),
        );
    }

    public function initiate(Payment $payment, Order $order): InitiationResult
    {
        $order->loadMissing(['items', 'shippingAddress', 'billingAddress']);
        $settings = resolve(PaymentSettings::class);
        $total = self::decimal($order->grand_total);

        $request = new CreateCheckoutFormInitializeRequest;
        $request->setLocale($order->getAttribute('locale') === 'en' ? Locale::EN : Locale::TR);
        $request->setConversationId($payment->reference);
        $request->setPrice($total);
        $request->setPaidPrice($total);
        $request->setCurrency($order->getAttribute('currency'));
        $request->setBasketId($payment->reference);
        $request->setPaymentGroup(PaymentGroup::PRODUCT);
        $request->setCallbackUrl(route('payments.return', 'iyzico'));
        $request->setEnabledInstallments($settings->max_installments > 1 ? range(1, $settings->max_installments) : [1]);

        $ship = $order->shippingAddress;
        $bill = $order->billingAddress ?? $ship;

        $buyer = new Buyer;
        $buyer->setId('ORDER-'.$order->id);
        $buyer->setName((string) $bill?->first_name);
        $buyer->setSurname((string) $bill?->last_name);
        $buyer->setGsmNumber((string) $order->getAttribute('phone'));
        $buyer->setEmail((string) $order->getAttribute('email'));
        $buyer->setIdentityNumber($bill?->getAttribute('identity_number') ?: $settings->iyzico_identity_fallback);
        $buyer->setRegistrationAddress((string) $bill?->address_line);
        $buyer->setIp((string) ($order->getAttribute('ip_address') ?: request()->ip()));
        $buyer->setCity((string) $bill?->province_name);
        $buyer->setCountry('Turkey');
        $request->setBuyer($buyer);

        $request->setShippingAddress($this->address($ship));
        $request->setBillingAddress($this->address($bill));
        $request->setBasketItems($this->basket($order));

        $response = $this->client->initialize($request);

        if ($response['status'] !== 'success' || blank($response['paymentPageUrl'])) {
            throw new RuntimeException('iyzico ödeme formu başlatılamadı: '.($response['errorMessage'] ?? 'bilinmeyen hata'));
        }

        // Başlatma yanıtı imzası: conversationId:token (doküman).
        if (filled($response['signature']) && ! hash_equals(self::sign([$response['conversationId'], $response['token']], $this->client->secretKey()), (string) $response['signature'])) {
            throw new RuntimeException('iyzico yanıt imzası doğrulanamadı.');
        }

        return InitiationResult::redirect((string) $response['paymentPageUrl'], $response['token']);
    }

    public function parseCallback(Request $request): GatewayResult
    {
        $token = (string) $request->input('token');

        if ($token === '' || strlen($token) > 200) {
            throw PaymentException::invalidSignature();
        }

        // Tarayıcının gönderdiğine değil, iyzico'nun sunucudan verdiği sonuca güvenilir.
        $r = $this->client->retrieve($token);

        $expected = self::sign([
            $r['paymentStatus'], $r['paymentId'], $r['currency'], $r['basketId'], $r['conversationId'],
            self::normalize($r['paidPrice']), self::normalize($r['price']), $r['token'],
        ], $this->client->secretKey());

        if (blank($r['signature']) || ! hash_equals($expected, (string) $r['signature']) || $r['token'] !== $token) {
            throw PaymentException::invalidSignature();
        }

        $succeeded = $r['status'] === 'success' && strtoupper((string) $r['paymentStatus']) === 'SUCCESS';
        $fraud = (int) ($r['fraudStatus'] ?? 1);

        return new GatewayResult(
            reference: (string) $r['conversationId'],
            succeeded: $succeeded && $fraud === 1,
            amount: self::kurus($r['price']),
            paidAmount: self::kurus($r['paidPrice']),
            currency: (string) $r['currency'],
            idempotencyKey: hash('sha256', 'iyzico|'.$token.'|'.$r['paymentStatus'].'|'.$fraud),
            providerPaymentId: $r['paymentId'] !== null ? (string) $r['paymentId'] : null,
            installments: max(1, (int) ($r['installment'] ?? 1)),
            cardLastFour: $r['lastFourDigits'] !== null ? substr((string) $r['lastFourDigits'], -4) : null,
            cardAssociation: $r['cardAssociation'] !== null ? (string) $r['cardAssociation'] : null,
            failureCode: $succeeded ? ($fraud === 1 ? null : 'fraud_review') : ($r['errorCode'] !== null ? (string) $r['errorCode'] : 'payment_failed'),
            failureMessage: $succeeded ? null : ($r['errorMessage'] !== null ? (string) $r['errorMessage'] : 'Ödeme tamamlanamadı.'),
            raw: ['paymentStatus' => $r['paymentStatus'], 'paymentId' => $r['paymentId'], 'fraudStatus' => $fraud, 'price' => $r['price'], 'paidPrice' => $r['paidPrice']],
            needsReview: $succeeded && $fraud === 0, // iyzico: 0 = incelemede, bildirim beklenmeli
        );
    }

    public function callbackResponse(GatewayResult $result): Response
    {
        return response('OK');
    }

    /** @return list<BasketItem> Kalemler toplamı ödeme tutarına eşit (kargo/ek ücretler sanal kalem). */
    private function basket(Order $order): array
    {
        $items = [];

        foreach ($order->items as $item) {
            /** @var OrderItem $item */
            $b = new BasketItem;
            $b->setId('ITEM-'.$item->id);
            $b->setName(mb_substr($item->name.($item->variant_label ? ' - '.$item->variant_label : ''), 0, 100));
            $b->setCategory1('Ürün');
            $b->setItemType(BasketItemType::PHYSICAL);
            $b->setPrice(self::decimal($item->line_total));
            $items[] = $b;
        }

        foreach (['shipping_total' => 'Kargo', 'gift_wrap_total' => 'Hediye paketi', 'payment_fee_total' => 'Ödeme ücreti'] as $field => $label) {
            /** @var Money $amount */
            $amount = $order->getAttribute($field);
            if (! $amount->isZero()) {
                $b = new BasketItem;
                $b->setId(strtoupper($field));
                $b->setName($label);
                $b->setCategory1('Hizmet');
                $b->setItemType(BasketItemType::VIRTUAL);
                $b->setPrice(self::decimal($amount));
                $items[] = $b;
            }
        }

        $sum = array_sum(array_map(fn (BasketItem $b): int => self::kurus($b->getPrice()), $items));
        if ($sum !== $order->grand_total->amount) {
            throw new RuntimeException('iyzico sepet toplamı sipariş toplamıyla eşleşmiyor.');
        }

        return $items;
    }

    private function address(?OrderAddress $a): Address
    {
        $address = new Address;
        $address->setContactName($a?->billing_type === 'corporate' && $a->company_name ? $a->company_name : (string) $a?->fullName());
        $address->setCity((string) $a?->province_name);
        $address->setCountry('Turkey');
        $address->setAddress($a instanceof OrderAddress ? $a->address_line.', '.$a->district_name : '');
        if ($a?->getAttribute('postal_code')) {
            $address->setZipCode((string) $a->getAttribute('postal_code'));
        }

        return $address;
    }

    /** "1299.90" — iyzico ondalık nokta ile. */
    public static function decimal(Money $m): string
    {
        return $m->toDecimal();
    }

    public static function kurus(mixed $decimal): ?int
    {
        return $decimal === null ? null : Money::parse(str_replace(',', '.', (string) $decimal) === '' ? '0' : (string) $decimal)->amount;
    }

    /** İmza için fiyat normalleştirme (doküman): 50.00 → 50, 10.50 → 10.5. */
    public static function normalize(mixed $price): string
    {
        $s = (string) $price;

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    /** @param list<mixed> $params */
    public static function sign(array $params, string $secret): string
    {
        return bin2hex(hash_hmac('sha256', implode(':', array_map(strval(...), $params)), $secret, true));
    }
}
