<?php

declare(strict_types=1);

namespace App\Domain\Checkout\Models;

use App\Domain\Cart\Models\Cart;
use App\Domain\Shipping\Models\ShippingMethod;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ödeme adımı oturumu. ULID kimliği sipariş için idempotency anahtarıdır.
 *
 * @property string $id
 * @property int $cart_id
 * @property int|null $order_id
 * @property array<string, mixed>|null $shipping_address
 * @property array<string, mixed>|null $billing_address
 * @property Carbon $expires_at
 */
#[Guarded(['*'])]
class CheckoutSession extends Model
{
    use HasUlids;

    protected function casts(): array
    {
        return [
            'shipping_address' => 'encrypted:array', // kişisel veri: veritabanında şifreli
            'billing_address' => 'encrypted:array',
            'gift_wrap' => 'boolean',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Cart, $this> */
    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    /** @return BelongsTo<ShippingMethod, $this> */
    public function shippingMethod(): BelongsTo
    {
        return $this->belongsTo(ShippingMethod::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
