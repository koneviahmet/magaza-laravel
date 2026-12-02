<?php

declare(strict_types=1);

namespace App\Domain\Payment\Contracts;

use App\Domain\Order\Models\Order;
use App\Domain\Payment\Data\GatewayResult;
use App\Domain\Payment\Data\InitiationResult;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Models\Payment;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ödeme sağlayıcısı sözleşmesi. Sürücüler DURUM DEĞİŞTİRMEZ: yalnızca sağlayıcıyla konuşur ve
 * doğrulanmış sonuç döndürür. Durum değişikliği tek yerde: MarkPaymentSucceeded/FailedAction.
 */
interface PaymentGateway
{
    public function code(): string;

    public function method(): PaymentMethod;

    /** Sağlayıcıda ödeme oturumu açar. Veritabanı transaction'ı DIŞINDA çağrılır. */
    public function initiate(Payment $payment, Order $order): InitiationResult;

    /** Gelen isteği doğrular ve yorumlar; imza geçersizse InvalidSignature fırlatır. Durum değiştirmez. */
    public function parseCallback(Request $request): GatewayResult;

    /** Bildirim için sağlayıcının beklediği HTTP yanıtı. */
    public function callbackResponse(GatewayResult $result): Response;

    public function isLive(): bool;
}
