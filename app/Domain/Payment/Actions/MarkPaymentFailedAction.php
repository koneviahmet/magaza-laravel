<?php

declare(strict_types=1);

namespace App\Domain\Payment\Actions;

use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Data\GatewayResult;
use App\Domain\Payment\Enums\PaymentAttemptStatus;
use App\Domain\Payment\Models\Payment;

/** Başarısız deneme: sipariş "ödeme bekleniyor"da kalır; müşteri rezervasyon süresi içinde yeniden deneyebilir. */
final class MarkPaymentFailedAction
{
    public function handle(Payment $payment, Order $order, GatewayResult $result): void
    {
        $payment->forceFill([
            'status' => PaymentAttemptStatus::Failed,
            'failure_code' => $result->failureCode,
            'failure_message' => mb_substr((string) $result->failureMessage, 0, 500),
            'failed_at' => now(),
        ])->save();

        if ($order->payment_status === PaymentStatus::Pending) {
            $order->forceFill(['payment_status' => PaymentStatus::Pending])->save();
        }
    }
}
