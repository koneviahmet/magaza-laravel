<?php

declare(strict_types=1);

namespace App\Domain\Payment\Actions;

use App\Domain\Order\Models\Order;
use App\Domain\Payment\Contracts\RefundsPayments;
use App\Domain\Payment\Enums\PaymentAttemptStatus;
use App\Domain\Payment\Exceptions\PaymentException;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\Refund;
use App\Domain\Payment\PaymentManager;
use App\Domain\Shared\ValueObjects\Money;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Siparişin başarılı kart ödemesini sağlayıcı üzerinden (tamamen/kısmen) iade eder (19.11).
 *
 * 1) Kilit altında: iade edilebilir tutar denetimi + bekleyen iade yok → "pending" kayıt (çift tıklama/eşzamanlılık koruması)
 * 2) Kilit DIŞINDA sağlayıcı çağrısı (ağ beklemesi veritabanını kilitlemez)
 * 3) Sonuç: başarılıysa payments.refunded_amount artar; her durumda işlem kaydı (maskelenmiş) yazılır.
 * Sipariş/iade talebi durumu burada DEĞİŞMEZ — çağıran (ReturnActions::refund vb.) yönetir.
 */
final readonly class RefundPaymentAction
{
    public function __construct(private PaymentManager $payments) {}

    public static function successfulPayment(Order $order): ?Payment
    {
        return Payment::query()->where('order_id', $order->id)->where('status', PaymentAttemptStatus::Succeeded)->latest('id')->first();
    }

    /** Sağlayıcı üzerinden iade edilebilir mi ve ne kadar? (panel düğmeleri için) */
    public function refundable(Order $order): ?Money
    {
        $payment = self::successfulPayment($order);
        if (! $payment instanceof Payment || ! $this->supports($payment)) {
            return null;
        }

        $left = $this->remaining($payment);

        return $left->isPositive() ? $left : null;
    }

    public function handle(Order $order, Money $amount, string $reason, ?User $user = null): Refund
    {
        if (! $amount->isPositive()) {
            throw new PaymentException('İade tutarı sıfırdan büyük olmalı.');
        }

        $refund = DB::transaction(function () use ($order, $amount, $reason, $user): Refund {
            /** @var Payment|null $payment */
            $payment = Payment::query()->where('order_id', $order->id)->where('status', PaymentAttemptStatus::Succeeded)->lockForUpdate()->latest('id')->first();

            if (! $payment instanceof Payment) {
                throw new PaymentException('Bu siparişte iade edilebilecek başarılı bir kart ödemesi yok.');
            }
            if (! $this->supports($payment)) {
                throw new PaymentException('Bu ödeme yöntemi sağlayıcı üzerinden iadeyi desteklemiyor; iadeyi elle yapın.');
            }
            if (Refund::query()->where('payment_id', $payment->id)->where('status', Refund::PENDING)->exists()) {
                throw new PaymentException('Bu ödeme için işlemde olan bir iade var. Sonucu bekleyin.');
            }

            $left = $this->remaining($payment);
            if ($amount->greaterThan($left)) {
                throw new PaymentException('İade tutarı, iade edilebilir tutarı ('.$left->format().') aşamaz.');
            }

            return Refund::query()->forceCreate([
                'payment_id' => $payment->id,
                'order_id' => $order->id,
                'amount' => $amount,
                'type' => $amount->equals($this->paid($payment)) ? 'full' : 'partial',
                'status' => Refund::PENDING,
                'reason' => mb_substr($reason, 0, 500),
                'requested_by' => $user?->getKey(),
            ]);
        });

        $payment = $refund->payment()->firstOrFail();
        $gateway = $this->payments->driver($payment->gateway);
        $started = microtime(true);

        try {
            $result = $gateway instanceof RefundsPayments
                ? $gateway->refund($payment, $amount, $refund->reference())
                : throw new PaymentException('Sağlayıcı iade desteklemiyor.');
        } catch (Throwable $e) {
            report($e);
            $this->finish($refund, $payment, false, null, 'Sağlayıcıya ulaşılamadı: '.class_basename($e), [], [], null, $started);

            throw new PaymentException('Sağlayıcıya ulaşılamadı; iade yapılmadı. Sağlayıcı panelinden kontrol edip tekrar deneyin.', $e->getCode(), $e);
        }

        $this->finish($refund, $payment, $result->succeeded, $result->providerRefundId, $result->error, $result->request, $result->response, $result->httpStatus, $started);

        if (! $result->succeeded) {
            throw new PaymentException('Sağlayıcı iadeyi reddetti: '.($result->error ?? 'bilinmeyen hata'));
        }

        activity('orders')->performedOn($order)->causedBy($user)->withProperties(['refund' => $refund->uuid, 'amount' => $amount->amount, 'gateway' => $payment->gateway])->log('Sağlayıcı üzerinden para iadesi');

        return $refund->refresh();
    }

    /**
     * @param  array<string, mixed>  $request
     * @param  array<string, mixed>  $response
     */
    private function finish(Refund $refund, Payment $payment, bool $ok, ?string $providerId, ?string $error, array $request, array $response, ?int $http, float $started): void
    {
        DB::transaction(function () use ($refund, $payment, $ok, $providerId, $error, $request, $response, $http, $started): void {
            $refund->forceFill([
                'status' => $ok ? Refund::SUCCEEDED : Refund::FAILED,
                'provider_refund_id' => $providerId,
                'completed_at' => $ok ? now() : null,
            ])->save();

            if ($ok) {
                Payment::query()->whereKey($payment->id)->increment('refunded_amount', $refund->amount->amount);
            }

            $payment->transactions()->forceCreate([
                'type' => 'refund',
                'status' => $ok ? 'success' : 'error',
                'amount' => $refund->amount->amount,
                'request_payload' => $request,
                'response_payload' => $response,
                'http_status' => $http,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'error_message' => $error !== null ? mb_substr($error, 0, 1000) : null,
            ]);
        });
    }

    private function supports(Payment $payment): bool
    {
        return $this->payments->has($payment->gateway) && $this->payments->driver($payment->gateway) instanceof RefundsPayments;
    }

    private function paid(Payment $payment): Money
    {
        return $payment->paid_amount ?? $payment->amount;
    }

    private function remaining(Payment $payment): Money
    {
        $refunded = Money::of((int) $payment->getRawOriginal('refunded_amount'), $this->paid($payment)->currency);
        $left = $this->paid($payment)->subtract($refunded);

        return $left->isNegative() ? Money::zero($left->currency) : $left;
    }
}
