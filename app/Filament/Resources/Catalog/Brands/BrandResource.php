<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Brands;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Support\SlugGenerator;
use App\Filament\Resources\Catalog\Brands\Pages\ManageBrands;
use App\Filament\Support\NavigationGroup;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class BrandResource extends Resource
{
    protected static ?string $model = Brand::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Catalog;

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'Marka';

    protected static ?string $pluralModelLabel = 'Markalar';

    protected static ?string $slug = 'markalar';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Ad')->required()->maxLength(120),
            TextInput::make('website')->label('Web sitesi')->url()->rule('starts_with:https://')->maxLength(255),
            Textarea::make('description')->label('Açıklama')->rows(3)->columnSpanFull(),
            SpatieMediaLibraryFileUpload::make('logo')->label('Logo')->collection('logo')
                ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(2048),
            Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->columns([
                SpatieMediaLibraryImageColumn::make('logo')->label('')->collection('logo')->circular(),
                TextColumn::make('name')->label('Marka')->searchable()->sortable(),
                TextColumn::make('products_count')->label('Ürün')->counts('products')->badge(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make()->mutateDataUsing(fn (array $data, Brand $record): array => self::prepare($data, $record)),
                DeleteAction::make(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data, ?Brand $record = null): array
    {
        $data['slug'] = SlugGenerator::unique((string) $data['name'], Brand::class, $record?->id);
        $data['description'] = isset($data['description']) ? strip_tags((string) $data['description']) : null;

        return $data;
    }

    public static function getPages(): array
    {
        return ['index' => ManageBrands::route('/')];
    }
}
