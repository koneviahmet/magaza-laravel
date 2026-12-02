<?php

declare(strict_types=1);

namespace App\Domain\Payment\Actions;

use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Events\OrderStatusChanged;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Data\GatewayResult;
use App\Domain\Payment\Enums\PaymentAttemptStatus;
use App\Domain\Payment\Events\PaymentNeedsReview;
use App\Domain\Payment\Events\PaymentSucceeded;
use App\Domain\Payment\Exceptions\PaymentException;
use App\Domain\Payment\Models\Payment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * "Ödendi"nin TEK yolu. Çağıran ödeme ve sipariş satırlarını (bu sırayla) kilitlemiş olmalı.
 * Tutar uyuşmazlığında sipariş ödenmiş SAYILMAZ; deneme incelemeye alınır.
 */
final class MarkPaymentSucceededAction
{
    public function handle(Payment $payment, Order $order, ?GatewayResult $result, string $actorType, ?int $actorId = null, ?int $confirmedAmount = null): void
    {
        $expected = $order->grand_total->amount;
        $reported = $result instanceof GatewayResult ? $result->amount : $confirmedAmount;
        $paid = $result instanceof GatewayResult ? $result->paidAmount : $confirmedAmount;
        $currency = $result instanceof GatewayResult ? $result->currency : $order->getAttribute('currency');

        if ($reported !== $expected || $payment->amount->amount !== $expected || $paid === null || $paid < $expected || $currency !== $order->getAttribute('currency')) {
            $this->review($payment, $order, 'amount_mismatch');

            throw PaymentException::amountMismatch();
        }

        if ($order->status === OrderStatus::Cancelled) {
            // Geç ödeme: rezervasyon süresi dolmuş ve sipariş iptal edilmiş — otomatik onaylanmaz.
            $this->review($payment, $order, 'late_payment');

            return;
        }

        try {
            $payment->forceFill([
                'status' => PaymentAttemptStatus::Succeeded,
                'succeeded_order_id' => $order->id, // benzersiz: ikinci başarılı ödeme DB'de reddedilir
                'paid_amount' => $paid,
                'installment_fee' => max(0, $paid - $expected),
                'installment_count' => $result instanceof GatewayResult ? $result->installments : 1,
                'provider_payment_id' => $result?->providerPaymentId,
                'card_last_four' => $result?->cardLastFour,
                'card_association' => $result?->cardAssociation,
                'succeeded_at' => now(),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            // Siparişin zaten başarılı bir ödemesi var: bu deneme iade/inceleme için işaretlenir.
            $payment->refresh(); // başarısız yazımın bellekteki değişikliklerini at
            $this->review($payment, $order, 'duplicate_payment');

            return;
        }

        $from = $order->status;
        $order->forceFill([
            'payment_status' => PaymentStatus::Paid,
            'payment_method' => $payment->method->value,
            'status' => $from === OrderStatus::PendingPayment ? OrderStatus::Confirmed : $from,
            'paid_at' => now(),
            'confirmed_at' => $from === OrderStatus::PendingPayment ? now() : $order->getAttribute('confirmed_at'),
            'reserved_until' => null,
        ])->save();

        $order->reservations()->where('status', 'active')->update(['status' => 'committed']);

        if ($from !== $order->status) {
            $order->statusHistory()->forceCreate([
                'from_status' => $from->value,
                'to_status' => $order->status->value,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'meta' => ['payment' => $payment->uuid],
            ]);
            $to = $order->status;
            DB::afterCommit(fn () => event(new OrderStatusChanged($order, $from, $to)));
        }

        DB::afterCommit(fn () => event(new PaymentSucceeded($payment, $order)));
    }

    private function review(Payment $payment, Order $order, string $reason): void
    {
        $payment->forceFill(['status' => PaymentAttemptStatus::NeedsReview, 'failure_code' => $reason])->save();

        if ($order->payment_status !== PaymentStatus::Paid) {
            $order->forceFill(['payment_status' => PaymentStatus::NeedsReview])->save();
        }

        DB::afterCommit(fn () => event(new PaymentNeedsReview($payment, $order, $reason)));
    }
}
