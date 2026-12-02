<?php

declare(strict_types=1);

namespace App\Domain\Payment\Drivers\Iyzico;

use Iyzipay\Model\AmountBaseRefund;
use Iyzipay\Model\CheckoutForm;
use Iyzipay\Model\CheckoutFormInitialize;
use Iyzipay\Model\Locale;
use Iyzipay\Options;
use Iyzipay\Request\AmountBaseRefundRequest;
use Iyzipay\Request\CreateCheckoutFormInitializeRequest;
use Iyzipay\Request\RetrieveCheckoutFormRequest;

/**
 * Resmi iyzico SDK'sı (iyzico/iyzipay-php) ile gerçek istemci.
 * Sandbox: https://sandbox-api.iyzipay.com · Canlı: https://api.iyzipay.com (iyzico dokümanı).
 */
final readonly class SdkIyzicoClient implements IyzicoClient
{
    public function __construct(
        private string $apiKey,
        private string $secretKey,
        private bool $sandbox,
    ) {}

    private function options(): Options
    {
        $options = new Options;
        $options->setApiKey($this->apiKey);
        $options->setSecretKey($this->secretKey);
        $options->setBaseUrl($this->sandbox ? 'https://sandbox-api.iyzipay.com' : 'https://api.iyzipay.com');

        return $options;
    }

    public function initialize(CreateCheckoutFormInitializeRequest $request): array
    {
        $response = CheckoutFormInitialize::create($request, $this->options());

        return [
            'status' => $response->getStatus(),
            'token' => $response->getToken(),
            'paymentPageUrl' => $response->getPaymentPageUrl(),
            'signature' => $response->getSignature(),
            'conversationId' => $response->getConversationId(),
            'errorCode' => $response->getErrorCode(),
            'errorMessage' => $response->getErrorMessage(),
        ];
    }

    public function retrieve(string $token): array
    {
        $request = new RetrieveCheckoutFormRequest;
        $request->setLocale(Locale::TR);
        $request->setToken($token);

        $r = CheckoutForm::retrieve($request, $this->options());

        return [
            'status' => $r->getStatus(),
            'paymentStatus' => $r->getPaymentStatus(),
            'paymentId' => $r->getPaymentId(),
            'currency' => $r->getCurrency(),
            'basketId' => $r->getBasketId(),
            'conversationId' => $r->getConversationId(),
            'paidPrice' => $r->getPaidPrice(),
            'price' => $r->getPrice(),
            'token' => $r->getToken(),
            'signature' => $r->getSignature(),
            'fraudStatus' => $r->getFraudStatus(),
            'installment' => $r->getInstallment(),
            'lastFourDigits' => $r->getLastFourDigits(),
            'cardAssociation' => $r->getCardAssociation(),
            'errorCode' => $r->getErrorCode(),
            'errorMessage' => $r->getErrorMessage(),
        ];
    }

    public function refund(string $paymentId, string $price, string $ip, string $conversationId): array
    {
        $request = new AmountBaseRefundRequest;
        $request->setLocale(Locale::TR);
        $request->setConversationId($conversationId);
        $request->setPaymentId($paymentId);
        $request->setPrice((float) $price);
        $request->setIp($ip);

        $r = AmountBaseRefund::create($request, $this->options());

        return [
            'status' => $r->getStatus(),
            'paymentId' => rescue(fn (): string => $r->getPaymentId(), null, false),
            'price' => rescue(fn (): string => (string) $r->getPrice(), null, false),
            'errorCode' => $r->getErrorCode(),
            'errorMessage' => $r->getErrorMessage(),
        ];
    }

    public function secretKey(): string
    {
        return $this->secretKey;
    }
}
