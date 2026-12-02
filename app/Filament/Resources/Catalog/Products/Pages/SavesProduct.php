<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Products\Pages;

use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Catalog\Actions\SaveProductAction;
use App\Domain\Catalog\Actions\SyncProductAttributesAction;
use App\Domain\Catalog\Actions\SyncProductRelationsAction;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Exceptions\CatalogRuleViolation;
use App\Domain\Catalog\Models\Product;
use App\Filament\Support\Admin;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;

/** Oluştur/Düzenle sayfalarının ortak kaydetme akışı: formu Action'lara devreder. */
trait SavesProduct
{
    /** @param array<string, mixed> $data */
    protected function saveProduct(array $data, ?Product $product = null): Product
    {
        $status = $data['status'] ?? ProductStatus::Draft;
        $status = $status instanceof ProductStatus ? $status : ProductStatus::from((string) $status);
        $attrs = (array) ($data['attrs'] ?? []);
        $relations = (array) ($data['relations'] ?? []);
        unset($data['attrs'], $data['relations']);

        try {
            // Yayın kuralları PublishProductAction'da: önce taslak olarak kaydet, sonra yayınla.
            $data['status'] = $status === ProductStatus::Published ? ($product instanceof Product ? $product->status : ProductStatus::Draft) : $status;
            $saved = resolve(SaveProductAction::class)->handle($data, $product, Admin::user());
            resolve(SyncProductAttributesAction::class)->handle($saved, $attrs);
            resolve(SyncProductRelationsAction::class)->handle($saved, $relations);

            if ($status === ProductStatus::Published && $saved->status !== ProductStatus::Published) {
                resolve(PublishProductAction::class)->handle($saved, $data['published_at'] ?? null);
            }

            return $saved;
        } catch (CatalogRuleViolation $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();

            throw new Halt($e->getMessage(), $e->getCode(), $e);
        }
    }
}
