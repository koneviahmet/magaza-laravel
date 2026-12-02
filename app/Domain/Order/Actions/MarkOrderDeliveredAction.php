<?php

declare(strict_types=1);

namespace App\Domain\Order\Actions;

use App\Domain\Order\Data\Actor;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Actions\MarkPaymentSucceededAction;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Models\Payment;
use App\Settings\OrderSettings;
use Illuminate\Support\Facades\DB;

/** Teslim edildi: cayma süresi başlar; kapıda ödemede tahsilat kaydedilir. */
final readonly class MarkOrderDeliveredAction
{
    public function __construct(
        private TransitionOrderStatusAction $transition,
        private MarkPaymentSucceededAction $paid,
    ) {}

    public function handle(Order $order, Actor $actor): Order
    {
        return DB::transaction(function () use ($order, $actor): Order {
            $locked = $this->transition->handle($order, OrderStatus::Delivered, $actor);

            $locked->forceFill(['return_window_ends_at' => now()->addDays(resolve(OrderSettings::class)->return_window_days)])->save();
            $locked->shipments()->whereNull('delivered_at')->update(['status' => 'delivered', 'delivered_at' => now()]);

            if ($locked->payment_status === PaymentStatus::CodPending) {
                $payment = Payment::query()->where('order_id', $locked->id)->where('method', PaymentMethod::CashOnDelivery->value)->latest('id')->lockForUpdate()->first();
                if ($payment !== null) {
                    $this->paid->handle($payment, $locked, null, $actor->type, $actor->id, $locked->grand_total->amount);
                }
            }

            return $locked;
        });
    }
}
