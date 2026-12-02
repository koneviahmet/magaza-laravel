<?php

declare(strict_types=1);

namespace App\Domain\Order\Models;

use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $quantity
 * @property string $status active | committed | released
 */
#[Guarded(['*'])]
class StockReservation extends Model
{
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'quantity' => 'integer'];
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }
}
