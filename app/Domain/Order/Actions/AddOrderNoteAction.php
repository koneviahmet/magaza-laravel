<?php

declare(strict_types=1);

namespace App\Domain\Order\Actions;

use App\Domain\Order\Models\Order;
use App\Domain\Order\Models\OrderNote;
use App\Models\User;

/** Sipariş notu: iç not veya müşteriye görünür not. Düz metin saklanır. */
final class AddOrderNoteAction
{
    public function handle(Order $order, User $author, string $body, bool $customerVisible = false): OrderNote
    {
        $note = new OrderNote;
        $note->forceFill([
            'order_id' => $order->id,
            'user_id' => $author->id,
            'body' => mb_substr(trim(strip_tags($body)), 0, 2000),
            'is_customer_visible' => $customerVisible,
        ])->save();

        return $note;
    }
}
