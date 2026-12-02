<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Products\Pages;

use App\Domain\Catalog\Actions\SyncProductAttributesAction;
use App\Domain\Catalog\Actions\SyncProductRelationsAction;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\Catalog\Products\ProductResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

class EditProduct extends EditRecord
{
    use SavesProduct;

    protected static string $resource = ProductResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Product $product */
        $product = $this->getRecord();
        $variant = $product->defaultVariant;

        // Türetilmiş/Money alanlar formda yok; Livewire durumuna girmesin.
        unset($data['min_price'], $data['max_price'], $data['search_text'], $data['rating_average'], $data['reviews_count'], $data['in_stock']);

        $data['categories'] = $product->categories()->pluck('categories.id')->all();
        $data['attrs'] = SyncProductAttributesAction::formState($product);
        $data['relations'] = SyncProductRelationsAction::formState($product);

        if ($variant !== null) {
            $data['default_variant'] = [
                'sku' => $variant->sku,
                'barcode' => $variant->barcode,
                'price' => MoneyInput::toInput($variant->price),
                'sale_price' => MoneyInput::toInput($variant->sale_price),
                'sale_starts_at' => $variant->sale_starts_at,
                'sale_ends_at' => $variant->sale_ends_at,
                'track_stock' => $variant->track_stock,
                'allow_backorder' => $variant->allow_backorder,
                'backorder_available_at' => $variant->backorder_available_at,
                'weight_grams' => $variant->weight_grams,
                'low_stock_threshold' => $variant->low_stock_threshold,
            ];
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Product $record */
        return $this->saveProduct($data, $record);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Mağazada gör')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->url(fn (): string => route('store.product', $this->getRecord() instanceof Product ? $this->getRecord()->slug : ''), shouldOpenInNewTab: true)
                ->visible(fn (): bool => $this->getRecord() instanceof Product && $this->getRecord()->status === ProductStatus::Published),
        ];
    }
}
