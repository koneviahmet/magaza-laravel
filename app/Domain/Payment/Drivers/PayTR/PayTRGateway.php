<?php

declare(strict_types=1);

namespace App\Domain\Payment\Drivers\PayTR;

use App\Domain\Order\Models\Order;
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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * PayTR iFrame API (dev.paytr.com/iframe-api).
 * 1) Sunucudan get-token: paytr_token = base64(HMAC-SHA256(merchant_key, merchant_id+user_ip+merchant_oid+email+payment_amount+user_basket+no_installment+max_installment+currency+test_mode + merchant_salt))
 * 2) Kendi sayfamızda https://www.paytr.com/odeme/guvenli/{token} iFrame'i
 * 3) Bildirim URL: hash = base64(HMAC-SHA256(merchant_key, merchant_oid+merchant_salt+status+total_amount)); yanıt düz "OK".
 * Başarı/başarısız dönüş URL'lerine veri gelmez: sipariş durumu yalnızca bildirimle değişir.
 */
final readonly class PayTRGateway implements PaymentGateway, RefundsPayments
{
    public const string TOKEN_URL = 'https://www.paytr.com/odeme/api/get-token';

    /** İade API (dev.paytr.com/iade-api): form POST; token = base64(HMAC-SHA256(merchant_key, merchant_id+merchant_oid+return_amount+merchant_salt)). */
    public const string REFUND_URL = 'https://www.paytr.com/odeme/iade';

    public const string IFRAME_URL = 'https://www.paytr.com/odeme/guvenli/';

    public function __construct(
        private string $merchantId,
        private string $merchantKey,
        private string $merchantSalt,
        private bool $testMode,
        private int $maxInstallments,
    ) {}

    public function code(): string
    {
        return 'paytr';
    }

    public function method(): PaymentMethod
    {
        return PaymentMethod::Card;
    }

    public function isLive(): bool
    {
        return ! $this->testMode;
    }

    public function initiate(Payment $payment, Order $order): InitiationResult
    {
        $order->loadMissing(['items', 'shippingAddress', 'billingAddress']);
        $address = $order->shippingAddress;

        $fields = [
            'merchant_id' => $this->merchantId,
            'user_ip' => (string) ($order->getAttribute('ip_address') ?: request()->ip()),
            'merchant_oid' => $payment->reference, // yalnızca harf/rakam, ≤ 64
            'email' => mb_substr((string) $order->getAttribute('email'), 0, 100),
            'payment_amount' => (string) $order->grand_total->amount, // tutar × 100
            'user_basket' => base64_encode((string) json_encode($this->basket($order), JSON_UNESCAPED_UNICODE)),
            'no_installment' => $this->maxInstallments > 1 ? '0' : '1',
            'max_installment' => (string) ($this->maxInstallments > 1 ? $this->maxInstallments : 0),
            'currency' => $order->getAttribute('currency') === 'TRY' ? 'TL' : (string) $order->getAttribute('currency'),
            'test_mode' => $this->testMode ? '1' : '0',
        ];

        $fields['paytr_token'] = self::token($fields, $this->merchantKey, $this->merchantSalt);
        $fields += [
            'user_name' => mb_substr((string) $order->getAttribute('customer_name'), 0, 60),
            'user_address' => mb_substr($address !== null ? $address->oneLine() : '', 0, 400),
            'user_phone' => mb_substr((string) $order->getAttribute('phone'), 0, 20),
            'merchant_ok_url' => URL::temporarySignedRoute('payments.paytr.back', now()->addDay(), ['payment' => $payment->uuid, 'result' => 'ok']),
            'merchant_fail_url' => URL::temporarySignedRoute('payments.paytr.back', now()->addDay(), ['payment' => $payment->uuid, 'result' => 'fail']),
            'timeout_limit' => '30',
            'debug_on' => app()->isProduction() ? '0' : '1',
            'lang' => $order->getAttribute('locale') === 'en' ? 'en' : 'tr',
        ];

        $response = Http::asForm()->timeout(20)->post(self::TOKEN_URL, $fields);
        $body = $response->json();

        if (! $response->successful() || ($body['status'] ?? null) !== 'success' || blank($body['token'] ?? null)) {
            throw new RuntimeException('PayTR token alınamadı: '.($body['reason'] ?? 'HTTP '.$response->status()));
        }

        return InitiationResult::redirect(
            URL::temporarySignedRoute('payments.paytr.frame', now()->addMinutes(30), ['payment' => $payment->uuid]),
            (string) $body['token'],
        );
    }

    public function parseCallback(Request $request): GatewayResult
    {
        $oid = (string) $request->input('merchant_oid');
        $status = (string) $request->input('status');
        $total = (string) $request->input('total_amount');

        $expected = base64_encode(hash_hmac('sha256', $oid.$this->merchantSalt.$status.$total, $this->merchantKey, true));

        if ($oid === '' || ! hash_equals($expected, (string) $request->input('hash'))) {
            throw PaymentException::invalidSignature();
        }

        $succeeded = $status === 'success';
        $currency = (string) $request->input('currency', 'TL');

        return new GatewayResult(
            reference: $oid,
            succeeded: $succeeded,
            amount: (int) $request->input('payment_amount'),  // ilk adımda gönderilen tutar × 100
            paidAmount: (int) $total,                         // tahsil edilen (taksit vade farkı dahil olabilir)
            currency: $currency === 'TL' ? 'TRY' : $currency,
            idempotencyKey: hash('sha256', 'paytr|'.$oid.'|'.$status.'|'.$total),
            failureCode: $succeeded ? null : (string) $request->input('failed_reason_code', 'failed'),
            failureMessage: $succeeded ? null : mb_substr((string) $request->input('failed_reason_msg', 'Ödeme tamamlanamadı.'), 0, 500),
            raw: ['merchant_oid' => $oid, 'status' => $status, 'total_amount' => $total, 'payment_amount' => $request->input('payment_amount'), 'payment_type' => $request->input('payment_type'), 'test_mode' => $request->input('test_mode')],
        );
    }

    /** PayTR yalnızca düz "OK" bekler; alınmazsa ödemeyi "devam ediyor" sayar ve tekrar bildirir. */
    public function callbackResponse(GatewayResult $result): Response
    {
        return response('OK', 200, ['Content-Type' => 'text/plain']);
    }

    /**
     * Tam veya kısmi iade. Tutar noktalı ondalık ("11.97"). Başarı: status=success; hata: status=error|failed + err_no/err_msg.
     */
    public function refund(Payment $payment, Money $amount, string $reference): RefundResult
    {
        $fields = [
            'merchant_id' => $this->merchantId,
            'merchant_oid' => $payment->reference,
            'return_amount' => $amount->toDecimal(),
            'reference_no' => mb_substr($reference, 0, 64),
        ];
        $fields['paytr_token'] = self::refundToken($fields['merchant_id'], $fields['merchant_oid'], $fields['return_amount'], $this->merchantKey, $this->merchantSalt);

        $response = Http::asForm()->timeout(60)->post(self::REFUND_URL, $fields);
        $body = (array) ($response->json() ?? []);
        $ok = $response->successful() && ($body['status'] ?? null) === 'success';

        return new RefundResult(
            succeeded: $ok,
            providerRefundId: $ok ? (string) ($body['reference_no'] ?? $reference) : null,
            error: $ok ? null : trim(($body['err_no'] ?? '').' '.($body['err_msg'] ?? ('HTTP '.$response->status()))),
            request: PayloadRedactor::redact($fields),
            response: PayloadRedactor::redact($body),
            httpStatus: $response->status(),
        );
    }

    public static function refundToken(string $merchantId, string $oid, string $amount, string $key, string $salt): string
    {
        return base64_encode(hash_hmac('sha256', $merchantId.$oid.$amount.$salt, $key, true));
    }

    /** @param array<string, string> $f */
    public static function token(array $f, string $key, string $salt): string
    {
        $hashStr = $f['merchant_id'].$f['user_ip'].$f['merchant_oid'].$f['email'].$f['payment_amount'].$f['user_basket']
            .$f['no_installment'].$f['max_installment'].$f['currency'].$f['test_mode'];

        return base64_encode(hash_hmac('sha256', $hashStr.$salt, $key, true));
    }

    public static function notificationHash(string $oid, string $status, string $total, string $key, string $salt): string
    {
        return base64_encode(hash_hmac('sha256', $oid.$salt.$status.$total, $key, true));
    }

    /** @return list<array{0: string, 1: string, 2: int}> [ad, birim fiyat "18.00", adet] */
    private function basket(Order $order): array
    {
        $lines = [];

        foreach ($order->items as $item) {
            /** @var OrderItem $item */
            $lines[] = [mb_substr($item->name.($item->variant_label ? ' - '.$item->variant_label : ''), 0, 100), $item->unit_price->toDecimal(), $item->quantity];
        }

        foreach (['shipping_total' => 'Kargo', 'gift_wrap_total' => 'Hediye paketi', 'payment_fee_total' => 'Ödeme ücreti'] as $field => $label) {
            /** @var Money $amount */
            $amount = $order->getAttribute($field);
            if (! $amount->isZero()) {
                $lines[] = [$label, $amount->toDecimal(), 1];
            }
        }

        return $lines;
    }
}
