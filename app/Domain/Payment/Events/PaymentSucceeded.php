<?php

declare(strict_types=1);

namespace App\Domain\Payment\Events;

use App\Domain\Order\Models\Order;
use App\Domain\Payment\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class PaymentSucceeded
{
    use Dispatchable;

    public function __construct(public Payment $payment, public Order $order) {}
}
