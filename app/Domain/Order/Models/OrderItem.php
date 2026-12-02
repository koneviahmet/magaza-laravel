<?php

declare(strict_types=1);

namespace App\Domain\Order\Models;

use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $name
 * @property string $sku
 * @property string|null $variant_label
 * @property int $quantity
 * @property Money $unit_price
 * @property Money|null $unit_list_price
 * @property Money $line_total
 * @property Money $vat_amount
 * @property int $vat_rate
 * @property int $refunded_quantity
 * @property int|null $product_variant_id
 */
#[Guarded(['*'])]
class OrderItem extends Model
{
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'unit_price' => MoneyCast::class,
            'unit_list_price' => MoneyCast::class,
            'discount_amount' => MoneyCast::class,
            'line_total' => MoneyCast::class,
            'vat_amount' => MoneyCast::class,
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
