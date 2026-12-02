<?php

declare(strict_types=1);

namespace App\Domain\Payment\Actions;

use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Data\InitiationResult;
use App\Domain\Payment\Enums\PaymentAttemptStatus;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Exceptions\PaymentException;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\PaymentManager;
use App\Domain\Payment\Support\PayloadRedactor;
use App\Domain\Payment\Support\PaymentReferenceGenerator;
use App\Settings\CheckoutSettings;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Kartla ödeme denemesi başlatır. Sipariş kilitlenir, eski bekleyen denemeler "superseded" olur,
 * rezervasyon uzatılır; sağlayıcı çağrısı transaction DIŞINDA yapılır.
 */
final readonly class InitiatePaymentAction
{
    public function __construct(private PaymentManager $payments) {}

    /** @return array{payment: Payment, result: InitiationResult} */
    public function handle(Order $order, PaymentMethod $method = PaymentMethod::Card): array
    {
        $gateway = $this->payments->forMethod($method);

        $payment = DB::transaction(function () use ($order, $method, $gateway): Payment {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_status === PaymentStatus::Paid) {
                throw PaymentException::alreadyCompleted();
            }

            if ($locked->status !== OrderStatus::PendingPayment) {
                throw PaymentException::orderNotPayable();
            }

            Payment::query()->where('order_id', $locked->id)->whereIn('status', ['created', 'pending'])
                ->update(['status' => PaymentAttemptStatus::Superseded->value]);

            $attempt = Payment::query()->where('order_id', $locked->id)->count() + 1;

            $payment = new Payment;
            $payment->forceFill([
                'order_id' => $locked->id,
                'gateway' => $gateway->code(),
                'method' => $method,
                'status' => PaymentAttemptStatus::Created,
                'reference' => PaymentReferenceGenerator::for($locked, $attempt),
                'amount' => $locked->grand_total,
                'currency' => $locked->getAttribute('currency'),
                'is_test' => ! $gateway->isLive(),
            ])->save();

            // Müşteri ödeme sayfasındayken stok serbest kalmasın.
            $until = now()->addMinutes(resolve(CheckoutSettings::class)->reservation_minutes);
            if ($locked->reserved_until === null || $locked->reserved_until->lt($until)) {
                $locked->forceFill(['reserved_until' => $until, 'payment_method' => $method->value])->save();
                $locked->reservations()->where('status', 'active')->update(['expires_at' => $until]);
            }

            return $payment;
        });

        $started = microtime(true);

        try {
            $result = $gateway->initiate($payment, $order);
        } catch (Throwable $e) {
            $payment->forceFill(['status' => PaymentAttemptStatus::Failed, 'failure_code' => 'initiate_error', 'failed_at' => now()])->save();
            $payment->transactions()->forceCreate(['type' => 'initiate', 'status' => 'error', 'error_message' => mb_substr($e->getMessage(), 0, 1000)]);

            throw $e;
        }

        $payment->forceFill([
            'status' => PaymentAttemptStatus::Pending,
            'provider_token' => $result->providerToken,
            'expires_at' => now()->addMinutes(30),
        ])->save();

        $payment->transactions()->forceCreate([
            'type' => 'initiate',
            'status' => 'success',
            'amount' => $payment->amount->amount,
            'response_payload' => PayloadRedactor::redact(['type' => $result->type, 'meta' => $result->meta]),
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);

        return ['payment' => $payment, 'result' => $result];
    }
}
