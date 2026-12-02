<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Attributes;

use App\Domain\Catalog\Enums\AttributeType;
use App\Domain\Catalog\Models\Attribute;
use App\Filament\Resources\Catalog\Attributes\Pages\CreateAttribute;
use App\Filament\Resources\Catalog\Attributes\Pages\EditAttribute;
use App\Filament\Resources\Catalog\Attributes\Pages\ListAttributes;
use App\Filament\Resources\Catalog\Attributes\RelationManagers\ValuesRelationManager;
use App\Filament\Support\NavigationGroup;
use BackedEnum;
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
use Filament\Tables\Table;
use UnitEnum;

class AttributeResource extends Resource
{
    protected static ?string $model = Attribute::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Catalog;

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'Özellik';

    protected static ?string $pluralModelLabel = 'Özellikler';

    protected static ?string $slug = 'ozellikler';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Ad')->required()->maxLength(80),
            TextInput::make('code')->label('Kod')->required()->maxLength(64)
                ->regex('/^[a-z][a-z0-9_]*$/')->unique(Attribute::class, 'code', ignoreRecord: true)
                ->helperText('Küçük harf ve alt çizgi: bead_count'),
            Select::make('type')->label('Tür')->options(AttributeType::class)->required()->live()
                ->disabledOn('edit')->helperText('Kayıttan sonra değiştirilemez.'),
            TextInput::make('unit')->label('Birim')->maxLength(16)->placeholder('mm, gr')
                ->visible(fn (Get $get): bool => $get('type') === AttributeType::Number || $get('type') === AttributeType::Number->value),
            Toggle::make('is_filterable')->label('Kategori sayfasında filtre olsun'),
            Toggle::make('is_variant_option')->label('Varyant ekseni olabilir (ör. boncuk ölçüsü)')
                ->visible(fn (Get $get): bool => in_array($get('type'), [AttributeType::Select, AttributeType::Select->value], true)),
            Toggle::make('is_visible_on_product')->label('Ürün sayfasındaki özellik tablosunda göster')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->columns([
                TextColumn::make('name')->label('Özellik')->searchable(query: fn ($query, string $search) => $query->where('name', 'like', "%{$search}%")),
                TextColumn::make('code')->label('Kod')->color('gray'),
                TextColumn::make('type')->label('Tür')->badge(),
                TextColumn::make('values_count')->label('Değer')->counts('values'),
                IconColumn::make('is_filterable')->label('Filtre')->boolean(),
                IconColumn::make('is_variant_option')->label('Varyant')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [ValuesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAttributes::route('/'),
            'create' => CreateAttribute::route('/create'),
            'edit' => EditAttribute::route('/{record}/edit'),
        ];
    }
}
