<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Enums;

use Filament\Support\Contracts\HasLabel;

enum PromotionType: string implements HasLabel
{
    case Automatic = 'automatic';
    case Coupon = 'coupon';

    public function getLabel(): string
    {
        return match ($this) {
            self::Automatic => 'Otomatik kampanya',
            self::Coupon => 'Kupon',
        };
    }
}
