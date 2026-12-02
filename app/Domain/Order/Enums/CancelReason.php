<?php

declare(strict_types=1);

namespace App\Domain\Order\Enums;

use Filament\Support\Contracts\HasLabel;

enum CancelReason: string implements HasLabel
{
    case CustomerRequest = 'customer_request';
    case PaymentTimeout = 'payment_timeout';
    case OutOfStock = 'out_of_stock';
    case FraudSuspected = 'fraud_suspected';
    case Undeliverable = 'undeliverable';
    case Other = 'admin_other';

    public function getLabel(): string
    {
        return match ($this) {
            self::CustomerRequest => 'Müşteri isteği',
            self::PaymentTimeout => 'Ödeme süresi doldu',
            self::OutOfStock => 'Stok yok',
            self::FraudSuspected => 'Şüpheli işlem',
            self::Undeliverable => 'Teslim edilemedi',
            self::Other => 'Diğer',
        };
    }
}
