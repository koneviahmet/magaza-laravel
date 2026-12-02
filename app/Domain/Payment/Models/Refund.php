<?php

declare(strict_types=1);

namespace App\Domain\Payment\Models;

use App\Domain\Order\Models\Order;
use App\Domain\Shared\Casts\MoneyCast;
use App\Domain\Shared\ValueObjects\Money;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Sağlayıcı üzerinden yapılan para iadesi. status: pending → succeeded | failed.
 *
 * @property int $id
 * @property string $uuid
 * @property int $payment_id
 * @property int $order_id
 * @property Money $amount
 * @property string $type full | partial
 * @property string $status
 * @property string $reason
 * @property string|null $provider_refund_id
 * @property int|null $requested_by
 * @property Carbon|null $completed_at
 */
#[Guarded(['*'])]
class Refund extends Model
{
    use HasUuids;

    public const string PENDING = 'pending';

    public const string SUCCEEDED = 'succeeded';

    public const string FAILED = 'failed';

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected function casts(): array
    {
        return ['amount' => MoneyCast::class, 'items' => 'array', 'completed_at' => 'datetime'];
    }

    /** Sağlayıcıya giden referans: harf/rakam, 32 karakter. */
    public function reference(): string
    {
        return 'R'.str_replace('-', '', $this->uuid);
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
