<?php

declare(strict_types=1);

namespace App\Filament\Resources\Content;

use App\Domain\Content\Models\Menu;
use App\Filament\Resources\Content\RelationManagers\MenuItemsRelationManager;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/** Menü yöneticisi: üst menü (boşsa kategori ağacı gösterilir) ve alt bilgi menüsü. */
class MenuResource extends Resource
{
    protected static ?string $model = Menu::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBars3;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Content;

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'Menü';

    protected static ?string $pluralModelLabel = 'Menüler';

    protected static ?string $slug = 'menuler';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageContent->value);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('location')->label('Konum')->options(fn (): array => Menu::locations())->required()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule): Unique => $rule),
            TextInput::make('name')->label('Ad')->required()->maxLength(80),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->withCount('items'))
            ->columns([
                TextColumn::make('name')->label('Ad'),
                TextColumn::make('location')->label('Konum')->formatStateUsing(fn (string $state): string => Menu::locations()[$state] ?? $state)->badge(),
                TextColumn::make('items_count')->label('Bağlantı'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [MenuItemsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMenus::route('/'),
            'create' => Pages\CreateMenu::route('/yeni'),
            'edit' => Pages\EditMenu::route('/{record}/duzenle'),
        ];
    }
}
