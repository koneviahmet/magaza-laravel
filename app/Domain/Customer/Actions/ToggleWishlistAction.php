<?php

declare(strict_types=1);

namespace App\Domain\Customer\Actions;

use App\Domain\Catalog\Models\Product;
use App\Domain\Customer\Models\Customer;

/** Favorilere ekle/çıkar. Döner: true = eklendi. */
final class ToggleWishlistAction
{
    public const int MAX_ITEMS = 200;

    public function handle(Customer $customer, Product $product): bool
    {
        $deleted = $customer->wishlist()->where('product_id', $product->id)->delete();

        if ($deleted > 0) {
            return false;
        }

        if ($customer->wishlist()->count() >= self::MAX_ITEMS) {
            throw new \DomainException(__('Favori listeniz dolu.'));
        }

        $customer->wishlist()->forceCreate(['product_id' => $product->id, 'created_at' => now()]);

        return true;
    }
}
