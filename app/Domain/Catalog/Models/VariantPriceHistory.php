<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Models;

use App\Domain\Shared\Casts\MoneyCast;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/** "Son 30 günün en düşük fiyatı" (Faz 13) için fiyat geçmişi. */
#[Fillable(['product_variant_id', 'price', 'sale_price', 'effective_price', 'effective_from', 'user_id'])]
#[Table(name: 'variant_price_history')]
#[WithoutTimestamps]
class VariantPriceHistory extends Model
{
    protected function casts(): array
    {
        return [
            'price' => MoneyCast::class,
            'sale_price' => MoneyCast::class,
            'effective_price' => MoneyCast::class,
            'effective_from' => 'datetime',
        ];
    }
}
