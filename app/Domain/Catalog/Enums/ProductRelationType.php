<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Enums;

use Filament\Support\Contracts\HasLabel;

enum ProductRelationType: string implements HasLabel
{
    case Related = 'related';
    case CrossSell = 'cross_sell';
    case UpSell = 'up_sell';

    public function getLabel(): string
    {
        return match ($this) {
            self::Related => 'İlgili ürün',
            self::CrossSell => 'Çapraz satış',
            self::UpSell => 'Üst satış',
        };
    }
}
