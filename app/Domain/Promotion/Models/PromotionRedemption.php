<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Models;

use App\Domain\Order\Models\Order;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property int $promotion_id @property int|null $coupon_id @property int $order_id @property string $status @property int $amount */
#[Guarded(['*'])]
class PromotionRedemption extends Model
{
    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
