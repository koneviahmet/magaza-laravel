<?php

declare(strict_types=1);

namespace App\Domain\Payment\Drivers;

use App\Domain\Order\Models\Order;
use App\Domain\Payment\Contracts\PaymentGateway;
use App\Domain\Payment\Contracts\RefundsPayments;
use App\Domain\Payment\Data\GatewayResult;
use App\Domain\Payment\Data\InitiationResult;
use App\Domain\Payment\Data\RefundResult;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Exceptions\PaymentException;
use App\Domain\Payment\Models\Payment;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * YALNIZCA YEREL/TEST: kart akışını gerçek sağlayıcı olmadan uçtan uca denemek için.
 * Barındırılan ödeme sayfasını taklit eder; dönüş HMAC ile imzalıdır (gerçek sağlayıcılardaki gibi).
 * Canlı ortamda PaymentManager bu sürücüyü kaydetmez.
 */
final class FakeCardGateway implements PaymentGateway, RefundsPayments
{
    public function code(): string
    {
        return 'fake';
    }

    public function method(): PaymentMethod
    {
        return PaymentMethod::Card;
    }

    public function initiate(Payment $payment, Order $order): InitiationResult
    {
        return InitiationResult::redirect(URL::temporarySignedRoute('payments.fake', now()->addMinutes(30), ['payment' => $payment->uuid]));
    }

    /** Yerel deneme: her iade başarılıdır (tutar "13,13" ise sağlayıcı reddi taklit edilir). */
    public function refund(Payment $payment, Money $amount, string $reference): RefundResult
    {
        return $amount->amount === 1313
            ? new RefundResult(false, error: '006 Sahte sağlayıcı reddi', request: ['amount' => $amount->amount])
            : new RefundResult(true, providerRefundId: $reference, request: ['amount' => $amount->amount]);
    }

    public static function sign(string $reference, string $status, int $amount): string
    {
        return hash_hmac('sha256', "{$reference}|{$status}|{$amount}", (string) config('app.key'));
    }

    public function parseCallback(Request $request): GatewayResult
    {
        $reference = (string) $request->input('reference');
        $status = (string) $request->input('status');
        $amount = (int) $request->input('amount');

        if (! hash_equals(self::sign($reference, $status, $amount), (string) $request->input('signature'))) {
            throw PaymentException::invalidSignature();
        }

        return new GatewayResult(
            reference: $reference,
            succeeded: $status === 'success',
            amount: $amount,
            paidAmount: $status === 'success' ? $amount : null,
            currency: store()->currency()->value,
            idempotencyKey: hash('sha256', "fake|{$reference}|{$status}|{$amount}"),
            providerPaymentId: 'FAKE-'.$reference,
            cardLastFour: $status === 'success' ? '0008' : null,
            cardAssociation: $status === 'success' ? 'TEST' : null,
            failureCode: $status === 'success' ? null : 'card_declined',
            failureMessage: $status === 'success' ? null : 'Kart reddedildi (test).',
            raw: ['reference' => $reference, 'status' => $status, 'amount' => $amount],
        );
    }

    public function callbackResponse(GatewayResult $result): Response
    {
        return response('OK');
    }

    public function isLive(): bool
    {
        return false;
    }
}
