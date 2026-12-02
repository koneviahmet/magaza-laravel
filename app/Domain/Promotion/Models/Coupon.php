<?php

declare(strict_types=1);

namespace App\Domain\Promotion\Models;

use App\Domain\Promotion\Support\CouponCode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $promotion_id
 * @property string $code
 * @property int|null $customer_id
 * @property int|null $usage_limit
 * @property int $usage_count
 * @property Carbon|null $expires_at
 * @property bool $is_active
 */
#[Fillable(['code', 'customer_id', 'usage_limit', 'expires_at', 'is_active', 'batch'])]
class Coupon extends Model
{
    protected $attributes = ['usage_count' => 0, 'is_active' => true, 'customer_id' => null, 'usage_limit' => null, 'expires_at' => null, 'batch' => null];

    protected static function booted(): void
    {
        static::saving(fn (Coupon $c): string => $c->code = CouponCode::normalize($c->code));
    }

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Promotion, $this> */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /** Kupon kendi başına kullanılabilir mi (kampanya ayrıca kontrol edilir). */
    public function isUsableBy(?int $customerId): bool
    {
        return $this->is_active
            && ($this->expires_at === null || $this->expires_at->isFuture())
            && ($this->usage_limit === null || $this->usage_count < $this->usage_limit)
            && ($this->customer_id === null || $this->customer_id === $customerId);
    }
}
