<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content;

use App\Domain\Content\Models\MenuItem;
use App\Domain\Content\Models\Redirect;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/** 301/302/410 yönlendirmeleri. Ürün/kategori/sayfa adresleri değişince kayıtlar otomatik eklenir. */
class RedirectResource extends Resource
{
    protected static ?string $model = Redirect::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Content;

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'Yönlendirme';

    protected static ?string $pluralModelLabel = 'Yönlendirmeler';

    protected static ?string $slug = 'yonlendirmeler';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageContent->value);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('source_path')->label('Eski adres')->required()->maxLength(500)->placeholder('/eski-sayfa')
                ->unique(ignoreRecord: true)->dehydrateStateUsing(fn (string $state): string => Redirect::normalize($state)),
            Select::make('status_code')->label('Tür')->options([301 => '301 — kalıcı', 302 => '302 — geçici', 410 => '410 — kaldırıldı'])->default(301)->required()->live(),
            TextInput::make('target')->label('Yeni adres')->maxLength(500)->placeholder('/yeni-sayfa veya https://…')
                ->required(fn (Get $get): bool => (int) $get('status_code') !== 410)
                ->visible(fn (Get $get): bool => (int) $get('status_code') !== 410)
                ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                    if (filled($value) && MenuItem::safeUrl((string) $value) === null) {
                        $fail('Adres / veya https:// ile başlamalı.');
                    }
                }),
            Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
            TextInput::make('notes')->label('Not')->maxLength(255)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('source_path')->label('Eski adres')->searchable()->fontFamily('mono'),
                TextColumn::make('target')->label('Yeni adres')->searchable()->placeholder('410')->fontFamily('mono'),
                TextColumn::make('status_code')->label('Kod')->badge(),
                TextColumn::make('hits')->label('Kullanım')->sortable(),
                TextColumn::make('last_hit_at')->label('Son')->since()->placeholder('—'),
                IconColumn::make('is_automatic')->label('Otomatik')->boolean(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([TernaryFilter::make('is_automatic')->label('Otomatik eklenen')])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageRedirects::route('/')];
    }
}
