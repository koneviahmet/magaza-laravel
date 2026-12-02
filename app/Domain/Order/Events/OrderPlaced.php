<?php

declare(strict_types=1);

namespace App\Domain\Order\Events;

use App\Domain\Order\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class OrderPlaced
{
    use Dispatchable;

    public function __construct(public Order $order) {}
}
