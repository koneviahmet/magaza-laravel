<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\StockMovementType;
use App\Domain\Catalog\Events\ProductBackInStock;
use App\Domain\Catalog\Events\StockAdjusted;
use App\Domain\Catalog\Events\StockDepleted;
use App\Domain\Catalog\Events\StockLow;
use App\Domain\Catalog\Exceptions\InsufficientStockException;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Stok değişiminin TEK yolu. Satır kilitli transaction içinde çalışır;
 * sepet/sipariş (Faz 6/8) de bunu kullanır.
 */
final class RecordStockMovementAction
{
    public function handle(
        ProductVariant $variant,
        int $quantity,
        StockMovementType $type,
        ?string $reason = null,
        ?User $user = null,
        ?Model $reference = null,
    ): StockMovement {
        return DB::transaction(function () use ($variant, $quantity, $type, $reason, $user, $reference): StockMovement {
            /** @var ProductVariant $locked */
            $locked = ProductVariant::query()->whereKey($variant->getKey())->lockForUpdate()->firstOrFail();

            $before = $locked->stock_quantity;
            $after = $before + $quantity;

            if ($quantity < 0 && $locked->track_stock && ! $locked->allow_backorder && $after < 0) {
                throw InsufficientStockException::for($locked->sku, $before, -$quantity);
            }

            $locked->forceFill(['stock_quantity' => $after])->save();

            $movement = StockMovement::query()->create([
                'product_variant_id' => $locked->id,
                'type' => $type,
                'quantity' => $quantity,
                'quantity_after' => $after,
                'reason' => $reason,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'user_id' => $user?->getKey(),
            ]);

            $variant->setRawAttributes($locked->getAttributes(), true);

            DB::afterCommit(function () use ($locked, $before, $after): void {
                event(new StockAdjusted($locked));
                $threshold = $locked->lowStockThreshold();

                if ($before > $threshold && $after <= $threshold && $after > 0) {
                    event(new StockLow($locked));
                }

                if ($before > 0 && $after <= 0) {
                    event(new StockDepleted($locked));
                }

                if ($before <= 0 && $after > 0) {
                    event(new ProductBackInStock($locked));
                }
            });

            resolve(RefreshProductAggregatesAction::class)->handle($locked->product);

            return $movement;
        });
    }

    /** Sayım: hedef miktara getirir (fark kadar hareket). */
    public function setLevel(ProductVariant $variant, int $target, ?string $reason = null, ?User $user = null): ?StockMovement
    {
        $diff = $target - $variant->fresh()?->stock_quantity;

        return $diff === 0 ? null : $this->handle($variant, $diff, StockMovementType::Correction, $reason ?? 'Sayım', $user);
    }
}
