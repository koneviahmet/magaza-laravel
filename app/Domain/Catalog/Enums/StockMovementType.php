<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Enums;

use Filament\Support\Contracts\HasLabel;

enum StockMovementType: string implements HasLabel
{
    case Initial = 'initial';
    case Adjustment = 'adjustment';
    case Restock = 'restock';
    case Sale = 'sale';
    case Cancellation = 'cancellation';
    case Return = 'return';
    case Import = 'import';
    case Correction = 'correction';

    public function getLabel(): string
    {
        return match ($this) {
            self::Initial => 'Açılış',
            self::Adjustment => 'Düzeltme',
            self::Restock => 'Stok girişi',
            self::Sale => 'Satış',
            self::Cancellation => 'İptal',
            self::Return => 'İade',
            self::Import => 'İçe aktarma',
            self::Correction => 'Sayım',
        };
    }
}
