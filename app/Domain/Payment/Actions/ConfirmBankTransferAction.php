<?php

declare(strict_types=1);

namespace App\Domain\Payment\Actions;

use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Enums\PaymentAttemptStatus;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Exceptions\PaymentException;
use App\Domain\Payment\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Yönetici, banka hesabındaki havaleyi gördükten sonra onaylar (gelen tutarı girer).
 * Tutar sipariş toplamıyla eşleşmezse onaylanmaz.
 */
final readonly class ConfirmBankTransferAction
{
    public function __construct(private MarkPaymentSucceededAction $succeeded) {}

    public function handle(Order $order, int $receivedAmount, User $admin): void
    {
        DB::transaction(function () use ($order, $receivedAmount, $admin): void {
            /** @var Payment|null $payment */
            $payment = Payment::query()->where('order_id', $order->id)->where('method', PaymentMethod::BankTransfer->value)
                ->whereIn('status', [PaymentAttemptStatus::Pending->value, PaymentAttemptStatus::Created->value])->latest('id')->lockForUpdate()->first();
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_status === PaymentStatus::Paid) {
                throw PaymentException::alreadyCompleted();
            }

            if ($payment === null) {
                throw PaymentException::methodUnavailable();
            }

            if ($receivedAmount !== $locked->grand_total->amount) {
                throw new PaymentException('Gelen tutar sipariş toplamıyla eşleşmiyor ('.$locked->grand_total->format().'). Eksik/fazla ödemeyi müşteriyle görüşün.');
            }

            $this->succeeded->handle($payment, $locked, null, 'admin', $admin->id, $receivedAmount);

            activity('payments')->causedBy($admin)->performedOn($locked)->log('Havale onaylandı');
        });
    }
}
