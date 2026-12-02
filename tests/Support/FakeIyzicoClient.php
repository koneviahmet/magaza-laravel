<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Payment\Drivers\Iyzico\IyzicoClient;
use App\Domain\Payment\Drivers\Iyzico\IyzicoGateway;
use Iyzipay\Request\CreateCheckoutFormInitializeRequest;

/** iyzico'yu taklit eder: yanıtları iyzico'nun imza formülüyle imzalar. */
final class FakeIyzicoClient implements IyzicoClient
{
    public ?CreateCheckoutFormInitializeRequest $lastRequest = null;

    /** @var array<string, mixed> */
    public array $retrieveOverrides = [];

    public bool $tamperSignature = false;

    public function __construct(public string $secret = 'test-secret') {}

    public function initialize(CreateCheckoutFormInitializeRequest $request): array
    {
        $this->lastRequest = $request;
        $token = 'tok_'.$request->getConversationId();

        return [
            'status' => 'success', 'token' => $token, 'paymentPageUrl' => 'https://sandbox-cpp.iyzipay.com?token='.$token,
            'signature' => IyzicoGateway::sign([$request->getConversationId(), $token], $this->secret),
            'conversationId' => $request->getConversationId(), 'errorCode' => null, 'errorMessage' => null,
        ];
    }

    public function retrieve(string $token): array
    {
        $req = $this->lastRequest;
        $r = [
            'status' => 'success', 'paymentStatus' => 'SUCCESS', 'paymentId' => '22416035', 'currency' => 'TRY',
            'basketId' => $req?->getBasketId(), 'conversationId' => $req?->getConversationId(),
            'paidPrice' => $req?->getPaidPrice(), 'price' => $req?->getPrice(), 'token' => $token,
            'fraudStatus' => 1, 'installment' => 1, 'lastFourDigits' => '0008', 'cardAssociation' => 'MASTER_CARD',
            'errorCode' => null, 'errorMessage' => null,
            ...$this->retrieveOverrides,
        ];
        $r['signature'] = IyzicoGateway::sign([
            $r['paymentStatus'], $r['paymentId'], $r['currency'], $r['basketId'], $r['conversationId'],
            IyzicoGateway::normalize($r['paidPrice']), IyzicoGateway::normalize($r['price']), $r['token'],
        ], $this->tamperSignature ? 'wrong' : $this->secret);

        return $r;
    }

    /** @var list<array{paymentId: string, price: string, ip: string, conversationId: string}> */
    public array $refunds = [];

    public ?string $refundError = null;

    public function refund(string $paymentId, string $price, string $ip, string $conversationId): array
    {
        $this->refunds[] = ['paymentId' => $paymentId, 'price' => $price, 'ip' => $ip, 'conversationId' => $conversationId];

        return $this->refundError === null
            ? ['status' => 'success', 'paymentId' => $paymentId, 'price' => $price, 'errorCode' => null, 'errorMessage' => null]
            : ['status' => 'failure', 'paymentId' => null, 'price' => null, 'errorCode' => '5115', 'errorMessage' => $this->refundError];
    }

    public function secretKey(): string
    {
        return $this->secret;
    }
}
