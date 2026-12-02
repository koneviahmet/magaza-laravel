<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Enums;

use Filament\Support\Contracts\HasLabel;

enum ActionType: string implements HasLabel
{
    case PercentageOff = 'percentage_off';
    case FixedAmountOff = 'fixed_amount_off';
    case BuyXPayY = 'buy_x_pay_y';
    case NthItemDiscount = 'nth_item_discount';
    case FreeShipping = 'free_shipping';
    case TieredPercentage = 'tiered_percentage';

    public function getLabel(): string
    {
        return match ($this) {
            self::PercentageOff => 'Yüzde indirim',
            self::FixedAmountOff => 'Sabit tutar indirim',
            self::BuyXPayY => 'X al Y öde',
            self::NthItemDiscount => 'N. ürüne indirim',
            self::FreeShipping => 'Ücretsiz kargo',
            self::TieredPercentage => 'Kademeli indirim (tutara göre %)',
        };
    }
}
