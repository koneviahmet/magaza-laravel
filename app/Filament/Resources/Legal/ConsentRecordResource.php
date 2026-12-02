<?php

declare(strict_types=1);

namespace App\Filament\Resources\Legal;

use App\Domain\Legal\Models\ConsentRecord;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Rıza ve izin kayıtları (salt okunur; ekleme dışında değiştirilemez). */
class ConsentRecordResource extends Resource
{
    protected static ?string $model = ConsentRecord::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHandRaised;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Customers;

    protected static ?string $modelLabel = 'Rıza kaydı';

    protected static ?string $pluralModelLabel = 'Rıza kayıtları';

    protected static ?string $slug = 'riza-kayitlari';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageCustomers->value);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['customer', 'document']))
            ->columns([
                TextColumn::make('occurred_at')->label('Tarih')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('purpose')->label('Konu')->formatStateUsing(fn (string $state): string => ConsentRecord::PURPOSES[$state] ?? $state),
                TextColumn::make('action')->label('İşlem')->badge()->color(fn (string $state): string => ['granted' => 'success', 'withdrawn' => 'danger'][$state] ?? 'gray')
                    ->formatStateUsing(fn (string $state): string => ['granted' => 'Verildi', 'withdrawn' => 'Geri çekildi', 'acknowledged' => 'Okundu'][$state] ?? $state),
                TextColumn::make('source')->label('Kaynak'),
                TextColumn::make('customer.email')->label('Müşteri')->placeholder('—'),
                TextColumn::make('document.version')->label('Metin sürümü')->placeholder('—'),
                TextColumn::make('iys_status')->label('İYS')->badge(),
            ])
            ->filters([
                SelectFilter::make('purpose')->label('Konu')->options(ConsentRecord::PURPOSES),
                SelectFilter::make('iys_status')->label('İYS')->options(['pending' => 'Bildirilecek', 'synced' => 'Bildirildi', 'n/a' => '—']),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListConsentRecords::route('/')];
    }
}
