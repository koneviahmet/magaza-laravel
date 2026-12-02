<?php

declare(strict_types=1);

namespace App\Domain\Payment\Drivers;

use App\Domain\Payment\Enums\PaymentMethod;

final class BankTransferGateway extends OfflineGateway
{
    public function code(): string
    {
        return 'bank_transfer';
    }

    public function method(): PaymentMethod
    {
        return PaymentMethod::BankTransfer;
    }
}
