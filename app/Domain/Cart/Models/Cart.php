<?php

declare(strict_types=1);

namespace App\Domain\Cart\Models;

use App\Domain\Cart\Enums\CartStatus;
use App\Domain\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Sepette fiyat saklanmaz; toplamlar her istekte CartPricer ile güncel katalogdan hesaplanır.
 *
 * @property int $id
 * @property CartStatus $status
 * @property string $currency
 */
#[Fillable(['customer_id', 'email', 'marketing_consent', 'coupon_code'])]
class Cart extends Model
{
    protected $attributes = ['status' => 'active', 'marketing_consent' => false];

    protected function casts(): array
    {
        return ['status' => CartStatus::class, 'last_activity_at' => 'datetime', 'abandoned_at' => 'datetime', 'marketing_consent' => 'boolean'];
    }

    /** @return HasMany<CartItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class)->orderBy('id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function isActive(): bool
    {
        return $this->status === CartStatus::Active;
    }
}
