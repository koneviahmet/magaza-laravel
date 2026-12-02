<?php

declare(strict_types=1);

namespace App\Domain\Shipping\Enums;

use Filament\Support\Contracts\HasLabel;

enum ShippingCalculatorType: string implements HasLabel
{
    case Flat = 'flat';
    case Weight = 'weight';
    case Region = 'region';

    public function getLabel(): string
    {
        return match ($this) {
            self::Flat => 'Sabit ücret',
            self::Weight => 'Ağırlığa göre',
            self::Region => 'Bölge / ile göre',
        };
    }
}
