<?php

declare(strict_types=1);

namespace App\Domain\Payment\Drivers;

use App\Domain\Payment\Enums\PaymentMethod;

final class CashOnDeliveryGateway extends OfflineGateway
{
    public function code(): string
    {
        return 'cash_on_delivery';
    }

    public function method(): PaymentMethod
    {
        return PaymentMethod::CashOnDelivery;
    }
}
