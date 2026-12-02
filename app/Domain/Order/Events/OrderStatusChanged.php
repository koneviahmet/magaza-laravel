<?php

declare(strict_types=1);

namespace App\Domain\Order\Events;

use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/** Bildirimler (Faz 12) bu olayı dinler. */
final readonly class OrderStatusChanged
{
    use Dispatchable;

    public function __construct(public Order $order, public OrderStatus $from, public OrderStatus $to) {}
}
