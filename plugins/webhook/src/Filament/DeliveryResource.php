<?php

declare(strict_types=1);

namespace Plugins\Webhook\Filament;

use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Plugins\Webhook\Models\Delivery;
use UnitEnum;

/** Eklentiler → Webhook gönderimleri (yalnızca okuma). İzin: plugin.webhook.view_deliveries */
class DeliveryResource extends Resource
{
    protected static ?string $model = Delivery::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Plugins;

    protected static ?string $modelLabel = 'Webhook gönderimi';

    protected static ?string $pluralModelLabel = 'Webhook gönderimleri';

    protected static ?string $slug = 'eklenti/webhook';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can('plugin.webhook.view_deliveries');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Zaman')->dateTime('d.m.Y H:i:s')->sortable(),
                TextColumn::make('event')->label('Olay')->badge(),
                TextColumn::make('reference')->label('Sipariş')->searchable()->placeholder('—'),
                IconColumn::make('success')->label('Başarılı')->boolean(),
                TextColumn::make('status_code')->label('HTTP')->placeholder('—'),
                TextColumn::make('attempts')->label('Deneme'),
                TextColumn::make('error')->label('Hata')->limit(60)->placeholder('—'),
            ])
            ->filters([TernaryFilter::make('success')->label('Başarılı')]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListDeliveries::route('/')];
    }
}
