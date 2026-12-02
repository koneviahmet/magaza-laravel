<?php

declare(strict_types=1);

namespace App\Domain\Payment\Support;

use App\Domain\Order\Models\Order;

/** Sağlayıcıya giden referans: yalnızca harf/rakam (TSB2026000123P2). Sipariş no tire içerdiği için doğrudan gönderilmez. */
final class PaymentReferenceGenerator
{
    public static function for(Order $order, int $attempt): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper($order->number)).'P'.$attempt;
    }
}
