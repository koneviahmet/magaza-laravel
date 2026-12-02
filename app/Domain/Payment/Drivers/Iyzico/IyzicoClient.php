<?php

declare(strict_types=1);

namespace App\Domain\Payment\Drivers\Iyzico;

use Iyzipay\Request\CreateCheckoutFormInitializeRequest;

/**
 * iyzico ile konuşan ince katman (testlerde sahte istemci yerine geçer).
 * Dönüş değerleri SDK nesnelerinden düz dizilere çevrilir.
 */
interface IyzicoClient
{
    /** @return array{status: ?string, token: ?string, paymentPageUrl: ?string, signature: ?string, conversationId: ?string, errorCode: ?string, errorMessage: ?string} */
    public function initialize(CreateCheckoutFormInitializeRequest $request): array;

    /** @return array<string, mixed> status, paymentStatus, paymentId, currency, basketId, conversationId, paidPrice, price, token, signature, fraudStatus, installment, lastFourDigits, cardAssociation, errorCode, errorMessage */
    public function retrieve(string $token): array;

    /**
     * Tutar bazlı iade (POST /v2/payment/refund — SDK AmountBaseRefund).
     *
     * @return array{status: ?string, paymentId: ?string, price: ?string, errorCode: ?string, errorMessage: ?string}
     */
    public function refund(string $paymentId, string $price, string $ip, string $conversationId): array;

    public function secretKey(): string;
}
