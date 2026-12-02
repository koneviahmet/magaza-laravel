<?php

declare(strict_types=1);

namespace App\Domain\Payment\Models;

use App\Domain\Order\Models\Order;
use App\Domain\Payment\Enums\PaymentAttemptStatus;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bir ödeme denemesi. Durum yalnızca MarkPaymentSucceeded/Failed Action'larıyla değişir.
 *
 * @property int $id
 * @property string $uuid
 * @property int $order_id
 * @property string $gateway
 * @property PaymentMethod $method
 * @property PaymentAttemptStatus $status
 * @property string $reference
 * @property Money $amount
 * @property Money|null $paid_amount
 * @property string $currency
 */
#[Guarded(['*'])]
#[Hidden(['provider_token'])]
class Payment extends Model
{
    use HasUuids;

    /**
     * UUID yalnızca uuid kolonunda; birincil anahtar artan sayı.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'status' => PaymentAttemptStatus::class,
            'amount' => MoneyCast::class,
            'paid_amount' => MoneyCast::class,
            'installment_fee' => MoneyCast::class,
            'refunded_amount' => MoneyCast::class,
            'provider_token' => 'encrypted',
            'is_test' => 'boolean',
            'meta' => 'array',
            'expires_at' => 'datetime',
            'succeeded_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<PaymentTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class)->latest('id');
    }
}
