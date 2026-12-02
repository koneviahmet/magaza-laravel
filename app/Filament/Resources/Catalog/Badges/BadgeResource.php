<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Badges;

use App\Domain\Catalog\Models\Badge;
use App\Filament\Resources\Catalog\Badges\Pages\ManageBadges;
use App\Filament\Support\NavigationGroup;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class BadgeResource extends Resource
{
    protected static ?string $model = Badge::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Catalog;

    protected static ?int $navigationSort = 50;

    protected static ?string $modelLabel = 'Rozet';

    protected static ?string $pluralModelLabel = 'Rozetler';

    protected static ?string $slug = 'rozetler';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Ad')->required()->maxLength(40),
            TextInput::make('code')->label('Kod')->required()->regex('/^[a-z][a-z0-9_]*$/')->maxLength(40)
                ->unique(Badge::class, 'code', ignoreRecord: true),
            ColorPicker::make('color')->label('Renk')->required()->regex('/^#[0-9a-fA-F]{6}$/'),
            Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')->reorderable('position')
            ->columns([
                ColorColumn::make('color')->label(''),
                TextColumn::make('name')->label('Rozet'),
                TextColumn::make('code')->label('Kod')->color('gray'),
                TextColumn::make('products_count')->label('Ürün')->counts('products'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageBadges::route('/')];
    }
}
