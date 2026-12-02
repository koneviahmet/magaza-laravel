<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Catalog\Models\ProductVariant;
use App\Filament\Resources\Catalog\Products\ProductResource;
use App\Filament\Support\Admin;
use App\Settings\CatalogSettings;
use App\Support\Auth\Permissions;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

class LowStockWidget extends TableWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Düşük stok';

    public static function canView(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageCatalog->value);
    }

    public function table(Table $table): Table
    {
        $default = resolve(CatalogSettings::class)->low_stock_threshold;

        return $table
            ->query(fn (): Builder => ProductVariant::query()
                ->with(['product', 'optionValues'])
                ->where('is_active', true)->where('track_stock', true)
                ->whereHas('product', fn (Builder $q) => $q->whereNull('deleted_at'))
                ->whereRaw('stock_quantity <= COALESCE(low_stock_threshold, ?)', [$default])
                ->orderBy('stock_quantity'))
            ->paginated([5, 10])
            ->defaultPaginationPageOption(5)
            ->emptyStateHeading('Düşük stoklu ürün yok')
            ->recordUrl(fn (ProductVariant $record): string => ProductResource::getUrl('edit', ['record' => $record->product_id]))
            ->columns([
                TextColumn::make('product.name')->label('Ürün'),
                TextColumn::make('options')->label('Seçenek')->state(fn (ProductVariant $record): string => $record->optionLabel()),
                TextColumn::make('sku')->label('SKU'),
                TextColumn::make('stock_quantity')->label('Stok')->badge()->color(fn (int $state): string => $state <= 0 ? 'danger' : 'warning'),
            ]);
    }
}
