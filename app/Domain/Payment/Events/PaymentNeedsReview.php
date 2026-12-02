<?php

declare(strict_types=1);

namespace App\Domain\Payment\Events;

use App\Domain\Order\Models\Order;
use App\Domain\Payment\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;

/** Tutar uyuşmazlığı, geç ödeme, çift ödeme veya sahtecilik şüphesi — yönetici incelemeli. */
final readonly class PaymentNeedsReview
{
    use Dispatchable;

    public function __construct(public Payment $payment, public Order $order, public string $reason) {}
}
