<?php

declare(strict_types=1);

namespace App\Domain\Cart\Actions;

use App\Domain\Cart\Exceptions\CartException;
use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Models\ProductVariant;
use App\Settings\CheckoutSettings;
use Illuminate\Support\Facades\DB;

/**
 * Sepete ekleme/güncelleme/silme. İstemciden yalnızca varyant kimliği ve adet gelir;
 * fiyat asla istemciden alınmaz. Sepet satırı kilitlenir (eşzamanlı istekler).
 */
final class CartActions
{
    public function add(Cart $cart, int $variantId, int $quantity = 1): CartItem
    {
        return DB::transaction(function () use ($cart, $variantId, $quantity): CartItem {
            $cart = $this->lock($cart);
            $variant = $this->sellableVariant($variantId);
            $existing = $cart->items()->where('product_variant_id', $variant->id)->first();

            if ($existing === null && $cart->items()->count() >= resolve(CheckoutSettings::class)->max_lines_per_cart) {
                throw CartException::tooManyLines(resolve(CheckoutSettings::class)->max_lines_per_cart);
            }

            $target = ($existing->quantity ?? 0) + max(1, $quantity);
            $this->assertQuantity($variant, $target);

            $item = $existing ?? new CartItem(['product_variant_id' => $variant->id]);
            $item->fill(['quantity' => $target, 'unit_price_seen' => $variant->pricing()->effective()->amount]);
            $cart->items()->save($item);
            $this->touch($cart);

            return $item;
        });
    }

    public function update(Cart $cart, int $itemId, int $quantity): void
    {
        DB::transaction(function () use ($cart, $itemId, $quantity): void {
            $cart = $this->lock($cart);
            $item = $cart->items()->whereKey($itemId)->firstOrFail(); // yalnızca bu sepetin satırı (IDOR)

            if ($quantity <= 0) {
                $item->delete();
            } else {
                $variant = $this->sellableVariant($item->product_variant_id);
                $this->assertQuantity($variant, $quantity);
                $item->update(['quantity' => $quantity, 'unit_price_seen' => $variant->pricing()->effective()->amount]);
            }

            $this->touch($cart);
        });
    }

    public function remove(Cart $cart, int $itemId): void
    {
        $this->update($cart, $itemId, 0);
    }

    private function lock(Cart $cart): Cart
    {
        $locked = Cart::query()->whereKey($cart->id)->lockForUpdate()->firstOrFail();

        if (! $locked->isActive()) {
            throw CartException::notActive();
        }

        return $locked;
    }

    private function sellableVariant(int $variantId): ProductVariant
    {
        $variant = ProductVariant::query()->with('product')->whereKey($variantId)->where('is_active', true)->first();

        if ($variant === null || $variant->product === null || ! $variant->product->isPublished()) {
            throw CartException::unavailable();
        }

        return $variant;
    }

    private function assertQuantity(ProductVariant $variant, int $quantity): void
    {
        $max = resolve(CheckoutSettings::class)->max_quantity_per_line;

        if ($quantity > $max) {
            throw CartException::maxPerLine($max);
        }

        if ($variant->track_stock && ! $variant->allow_backorder && $quantity > $variant->stock_quantity) {
            throw CartException::outOfStock(max(0, $variant->stock_quantity));
        }
    }

    private function touch(Cart $cart): void
    {
        $cart->forceFill(['last_activity_at' => now(), 'abandoned_at' => null])->save();
    }
}
