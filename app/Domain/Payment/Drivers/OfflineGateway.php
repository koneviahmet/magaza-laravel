<?php

declare(strict_types=1);

namespace App\Domain\Payment\Drivers;

use App\Domain\Order\Models\Order;
use App\Domain\Payment\Contracts\PaymentGateway;
use App\Domain\Payment\Data\GatewayResult;
use App\Domain\Payment\Data\InitiationResult;
use App\Domain\Payment\Exceptions\PaymentException;
use App\Domain\Payment\Models\Payment;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Çevrim dışı yöntemler: sağlayıcı bildirimi yoktur; tahsilatı yönetici onaylar. */
abstract class OfflineGateway implements PaymentGateway
{
    public function initiate(Payment $payment, Order $order): InitiationResult
    {
        return InitiationResult::offline();
    }

    public function parseCallback(Request $request): GatewayResult
    {
        throw PaymentException::invalidSignature();
    }

    public function callbackResponse(GatewayResult $result): Response
    {
        return response('', 404);
    }

    public function isLive(): bool
    {
        return true;
    }
}
