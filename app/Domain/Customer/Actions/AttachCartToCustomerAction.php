<?php

declare(strict_types=1);

namespace App\Domain\Customer\Actions;

use App\Domain\Cart\Enums\CartStatus;
use App\Domain\Cart\Models\Cart;
use App\Domain\Customer\Models\Customer;
use Illuminate\Support\Facades\DB;

/**
 * Girişte sepeti müşteriye bağlar. Müşterinin başka cihazda kalmış aktif sepeti varsa ürünleri
 * bu sepete taşınır (aynı ürün iki sepette varsa büyük adet kalır — iki kez sayılmaz).
 */
final class AttachCartToCustomerAction
{
    public function handle(Customer $customer, ?Cart $current): void
    {
        if (! $current instanceof Cart) {
            return;
        }

        DB::transaction(function () use ($customer, $current): void {
            $others = Cart::query()->where('customer_id', $customer->id)->where('status', CartStatus::Active)
                ->whereKeyNot($current->id)->lockForUpdate()->get();

            foreach ($others as $old) {
                foreach ($old->items()->get() as $item) {
                    $existing = $current->items()->where('product_variant_id', $item->product_variant_id)->first();
                    if ($existing === null) {
                        $item->forceFill(['cart_id' => $current->id])->save();
                    } elseif ($item->quantity > $existing->quantity) {
                        $existing->forceFill(['quantity' => $item->quantity])->save();
                    }
                }
                $old->forceFill(['status' => CartStatus::Merged])->save();
            }

            $current->forceFill(['customer_id' => $customer->id, 'last_activity_at' => now()])->save();
        });
    }
}
