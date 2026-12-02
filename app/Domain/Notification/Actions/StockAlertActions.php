<?php

declare(strict_types=1);

namespace App\Domain\Notification\Actions;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Notification\Models\StockAlert;
use App\Domain\Notification\Notifications\BackInStock;
use App\Domain\Notification\Notifications\ConfirmStockAlert;

/**
 * "Stok gelince haber ver". Üyede doğrudan onaylı (doğrulanmış e-posta); misafirde onay bağlantısıyla.
 * Stok geri geldiğinde onaylı taleplere TEK SEFER e-posta gider.
 */
final class StockAlertActions
{
    /** Yanıt her durumda aynıdır (e-postanın kayıtlı olup olmadığı sızmaz). */
    public function subscribe(ProductVariant $variant, string $email, ?int $customerId, bool $verified): void
    {
        $email = mb_strtolower(trim($email));
        $alert = StockAlert::query()->where('product_variant_id', $variant->id)->where('email', $email)->first();

        if ($alert instanceof StockAlert && $alert->getAttribute('notified_at') === null) {
            return; // zaten bekliyor
        }

        $alert ??= new StockAlert;
        $alert->forceFill([
            'product_variant_id' => $variant->id,
            'email' => $email,
            'customer_id' => $customerId,
            'confirmed_at' => $verified ? now() : null,
            'notified_at' => null,
        ])->save();

        if (! $verified) {
            $alert->notify(new ConfirmStockAlert($alert));
        }
    }

    public function confirm(StockAlert $alert): void
    {
        $alert->forceFill(['confirmed_at' => $alert->getAttribute('confirmed_at') ?? now()])->save();
    }

    public function dispatchFor(ProductVariant $variant): int
    {
        $sent = 0;
        StockAlert::query()->where('product_variant_id', $variant->id)->whereNotNull('confirmed_at')->whereNull('notified_at')
            ->chunkById(200, function ($alerts) use ($variant, &$sent): void {
                foreach ($alerts as $alert) {
                    // Önce işaretle: kuyruk tekrar denese bile ikinci e-posta gitmez.
                    $updated = StockAlert::query()->whereKey($alert->id)->whereNull('notified_at')->update(['notified_at' => now()]);
                    if ($updated === 1) {
                        $alert->notify(new BackInStock($variant));
                        $sent++;
                    }
                }
            });

        return $sent;
    }
}
