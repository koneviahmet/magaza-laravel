<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\StockMovementType;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Stok hareketi — yalnızca ekleme (append-only). Güncellenemez, silinemez.
 *
 * @property StockMovementType $type
 * @property int $quantity
 * @property int $quantity_after
 */
#[Fillable(['product_variant_id', 'type', 'quantity', 'quantity_after', 'reason', 'reference_type', 'reference_id', 'user_id'])]
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['type' => StockMovementType::class, 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Stok hareketleri değiştirilemez.'));
        static::deleting(fn (): never => throw new LogicException('Stok hareketleri silinemez.'));
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphTo<Model, $this> */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
