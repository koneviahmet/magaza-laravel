<?php

declare(strict_types=1);

namespace App\Domain\Notification\Models;

use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\Notifiable;

/** @property int $id @property int $product_variant_id @property string $email */
#[Guarded(['*'])]
class StockAlert extends Model
{
    use Notifiable;

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime', 'notified_at' => 'datetime'];
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function routeNotificationForMail(): string
    {
        return $this->email;
    }
}
