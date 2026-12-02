<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Products\RelationManagers;

use App\Domain\Catalog\Enums\StockMovementType;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Ürünün tüm varyantlarının stok hareketleri — salt okunur. */
class StockMovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'stockMovements';

    protected static ?string $title = 'Stok hareketleri';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['variant.optionValues', 'user']))
            ->columns([
                TextColumn::make('created_at')->label('Tarih')->dateTime('d.m.Y H:i'),
                TextColumn::make('variant.sku')->label('SKU'),
                TextColumn::make('type')->label('Tür')->badge(),
                TextColumn::make('quantity')->label('Miktar')
                    ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : '').$state)
                    ->color(fn (int $state): string => $state > 0 ? 'success' : 'danger'),
                TextColumn::make('quantity_after')->label('Sonraki stok'),
                TextColumn::make('reason')->label('Neden')->placeholder('—')->wrap(),
                TextColumn::make('user.name')->label('Yapan')->placeholder('Sistem'),
            ])
            ->filters([
                SelectFilter::make('type')->label('Tür')->options(StockMovementType::class),
            ]);
    }
}
