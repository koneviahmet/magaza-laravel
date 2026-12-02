<?php

declare(strict_types=1);

namespace App\Domain\Payment\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentMethod: string implements HasLabel
{
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case CashOnDelivery = 'cash_on_delivery';

    public function getLabel(): string
    {
        return match ($this) {
            self::Card => 'Kredi / banka kartı',
            self::BankTransfer => 'Havale / EFT',
            self::CashOnDelivery => 'Kapıda ödeme',
        };
    }
}
