<?php

declare(strict_types=1);

namespace App\Domain\Payment\Actions;

use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Data\GatewayResult;
use App\Domain\Payment\Enums\PaymentAttemptStatus;
use App\Domain\Payment\Exceptions\PaymentException;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\PaymentCallback;
use App\Domain\Payment\PaymentManager;
use App\Domain\Payment\Support\PayloadRedactor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Tüm sağlayıcı dönüşlerinin TEK giriş noktası:
 * imza doğrula → bildirim kutusuna yaz (tekrar gelen yok sayılır) → ödeme ve sipariş kilitli işlenir.
 */
final readonly class HandlePaymentCallbackAction
{
    public function __construct(
        private PaymentManager $payments,
        private MarkPaymentSucceededAction $succeeded,
        private MarkPaymentFailedAction $failed,
    ) {}

    /** @return array{payment: Payment|null, result: GatewayResult|null, status: string} */
    public function handle(string $gatewayCode, Request $request, string $channel): array
    {
        $gateway = $this->payments->driver($gatewayCode);

        try {
            $result = $gateway->parseCallback($request);
        } catch (PaymentException $e) {
            Log::warning('Ödeme bildirimi imzası geçersiz', ['gateway' => $gatewayCode, 'ip' => $request->ip()]);

            return ['payment' => null, 'result' => null, 'status' => 'rejected'];
        }

        $inbox = new PaymentCallback;
        $inbox->forceFill([
            'gateway' => $gatewayCode,
            'idempotency_key' => $result->idempotencyKey,
            'channel' => $channel,
            'payload' => json_encode(PayloadRedactor::redact($result->raw)),
            'signature_valid' => true,
            'ip_address' => $request->ip(),
        ]);

        try {
            $inbox->save();
        } catch (UniqueConstraintViolationException) {
            $payment = Payment::query()->where('reference', $result->reference)->first();

            return ['payment' => $payment, 'result' => $result, 'status' => 'duplicate'];
        }

        $status = DB::transaction(function () use ($result): array {
            /** @var Payment|null $payment */
            $payment = Payment::query()->where('reference', $result->reference)->lockForUpdate()->first();

            if ($payment === null) {
                return [null, 'rejected', 'Bilinmeyen referans'];
            }

            /** @var Order $order */
            $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();

            if ($payment->status->isFinal()) {
                return [$payment, 'processed', 'Zaten sonuçlanmış'];
            }

            $payment->transactions()->forceCreate([
                'type' => 'callback',
                'status' => $result->succeeded ? 'success' : 'failure',
                'amount' => $result->amount,
                'response_payload' => PayloadRedactor::redact($result->raw),
            ]);

            if ($result->needsReview) {
                $payment->forceFill(['status' => PaymentAttemptStatus::NeedsReview, 'failure_code' => $result->failureCode])->save();
                $order->forceFill(['payment_status' => PaymentStatus::NeedsReview])->save();

                return [$payment, 'processed', 'Sağlayıcı incelemesinde'];
            }

            if ($result->succeeded) {
                try {
                    $this->succeeded->handle($payment, $order, $result, 'gateway');
                } catch (PaymentException $e) {
                    return [$payment, 'processed', $e->getMessage()];
                }
            } else {
                $this->failed->handle($payment, $order, $result);
            }

            return [$payment, 'processed', null];
        });

        [$payment, $processing, $note] = $status;
        $inbox->forceFill(['payment_id' => $payment?->id, 'processing_status' => $processing, 'result_note' => $note, 'processed_at' => now()])->save();

        return ['payment' => $payment?->refresh(), 'result' => $result, 'status' => $processing];
    }
}
