<?php

declare(strict_types=1);

namespace App\Domain\Order\Models;

use App\Domain\Customer\Models\Customer;
use App\Domain\Order\Enums\CancelReason;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Promotion\Models\OrderAdjustment;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Sipariş — sipariş anındaki bilgilerin kopyası. Durum/toplam alanları yalnızca Action'larla yazılır.
 *
 * @property int $id
 * @property string $number
 * @property OrderStatus $status
 * @property PaymentStatus $payment_status
 * @property Money $subtotal
 * @property Money $discount_total
 * @property Money $shipping_total
 * @property Money $gift_wrap_total
 * @property Money $payment_fee_total
 * @property Money $vat_total
 * @property Money $grand_total
 * @property list<array{rate: int, base: int, vat: int}> $vat_breakdown
 * @property array<string, mixed> $shipping_method_snapshot
 * @property Carbon $placed_at
 * @property Carbon|null $reserved_until
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $shipped_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $return_window_ends_at
 * @property CancelReason|null $cancel_reason
 */
#[Guarded(['*'])]
#[Hidden(['access_token_hash', 'ip_address', 'user_agent'])]
class Order extends Model
{
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'subtotal' => MoneyCast::class,
            'discount_total' => MoneyCast::class,
            'shipping_total' => MoneyCast::class,
            'payment_fee_total' => MoneyCast::class,
            'gift_wrap_total' => MoneyCast::class,
            'vat_total' => MoneyCast::class,
            'grand_total' => MoneyCast::class,
            'vat_breakdown' => 'array',
            'shipping_method_snapshot' => 'array',
            'prices_include_vat' => 'boolean',
            'gift_wrap' => 'boolean',
            'placed_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'return_window_ends_at' => 'datetime',
            'cancel_reason' => CancelReason::class,
            'reserved_until' => 'datetime',
        ];
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasOne<OrderAddress, $this> */
    public function shippingAddress(): HasOne
    {
        return $this->hasOne(OrderAddress::class)->where('type', 'shipping');
    }

    /** @return HasOne<OrderAddress, $this> */
    public function billingAddress(): HasOne
    {
        return $this->hasOne(OrderAddress::class)->where('type', 'billing');
    }

    /** @return HasMany<OrderAgreement, $this> */
    public function agreements(): HasMany
    {
        return $this->hasMany(OrderAgreement::class);
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->latest('id');
    }

    /** @return HasMany<StockReservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('id');
    }

    /** @return HasMany<OrderNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(OrderNote::class)->latest('id');
    }

    /** @return HasMany<Shipment, $this> */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->latest('id');
    }

    /** @return HasMany<OrderAdjustment, $this> */
    public function adjustments(): HasMany
    {
        return $this->hasMany(OrderAdjustment::class);
    }

    /** @return HasMany<ReturnRequest, $this> */
    public function returnRequests(): HasMany
    {
        return $this->hasMany(ReturnRequest::class)->latest('id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function verifiesAccessToken(?string $token): bool
    {
        return is_string($token) && $token !== '' && hash_equals($this->getAttribute('access_token_hash'), hash('sha256', $token));
    }
}
