<?php

declare(strict_types=1);

namespace App\Domain\Order\Models;

use App\Domain\Order\Enums\Carrier;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property Carrier $carrier
 * @property string|null $carrier_name
 * @property string|null $tracking_number
 * @property string|null $tracking_url
 */
#[Guarded(['*'])]
class Shipment extends Model
{
    protected function casts(): array
    {
        return ['carrier' => Carrier::class, 'shipped_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    /** @return HasMany<ShipmentItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ShipmentItem::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function carrierLabel(): string
    {
        return $this->carrier === Carrier::Other && $this->carrier_name ? $this->carrier_name : $this->carrier->getLabel();
    }
}
