<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Categories;

use App\Domain\Catalog\Actions\CategoryActions;
use App\Domain\Catalog\Exceptions\CatalogRuleViolation;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\Category;
use App\Filament\Resources\Catalog\Categories\Pages\CreateCategory;
use App\Filament\Resources\Catalog\Categories\Pages\EditCategory;
use App\Filament\Resources\Catalog\Categories\Pages\ListCategories;
use App\Filament\Support\NavigationGroup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Kalnoy\Nestedset\QueryBuilder;
use UnitEnum;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Catalog;

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'Kategori';

    protected static ?string $pluralModelLabel = 'Kategoriler';

    protected static ?string $slug = 'kategoriler';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->columnSpanFull()->tabs([
                Tab::make('Genel')->columns(2)->schema([
                    TextInput::make('name')->label('Ad')->required()->maxLength(120),
                    TextInput::make('slug')->label('Adres (slug)')->maxLength(160)
                        ->helperText('Boş bırakılırsa addan üretilir.'),
                    Select::make('parent_id')->label('Üst kategori')
                        ->options(fn (?Category $record): array => self::parentOptions($record))
                        ->searchable()->placeholder('— Ana kategori —'),
                    Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
                    Toggle::make('show_in_menu')->label('Menüde göster')->default(true)->inline(false),
                    RichEditor::make('description')->label('Açıklama')->columnSpanFull()
                        ->toolbarButtons(['bold', 'italic', 'underline', 'link', 'h2', 'h3', 'bulletList', 'orderedList', 'blockquote']),
                ]),
                Tab::make('Görseller')->columns(2)->schema([
                    SpatieMediaLibraryFileUpload::make('image')->label('Kategori görseli')->collection('image')
                        ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096),
                    SpatieMediaLibraryFileUpload::make('banner')->label('Banner')->collection('banner')
                        ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(6144),
                ]),
                Tab::make('Filtreler')->schema([
                    Select::make('filterAttributes')->label('Bu kategoride filtre olarak gösterilecek özellikler')
                        ->relationship('filterAttributes', 'code')
                        ->getOptionLabelFromRecordUsing(fn (Attribute $record): string => (string) $record->getTranslation('name', app()->getLocale()))
                        ->multiple()->preload(),
                ]),
                Tab::make('SEO')->schema([
                    TextInput::make('meta_title')->label('SEO başlığı')->maxLength(70),
                    Textarea::make('meta_description')->label('SEO açıklaması')->rows(2)->maxLength(160),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (QueryBuilder $query): QueryBuilder => $query->withDepth()->withCount('products')->defaultOrder())
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Kategori')
                    ->formatStateUsing(fn (Category $record): string => str_repeat('— ', (int) $record->depth).$record->getTranslation('name', app()->getLocale()))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where('name', 'like', "%{$search}%")),
                TextColumn::make('slug')->label('Adres')->color('gray'),
                TextColumn::make('products_count')->label('Ürün')->badge(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                IconColumn::make('show_in_menu')->label('Menü')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    Action::make('up')->label('Yukarı taşı')->icon(Heroicon::OutlinedArrowUp)
                        ->action(fn (Category $record) => resolve(CategoryActions::class)->moveUp($record)),
                    Action::make('down')->label('Aşağı taşı')->icon(Heroicon::OutlinedArrowDown)
                        ->action(fn (Category $record) => resolve(CategoryActions::class)->moveDown($record)),
                    Action::make('delete')->label('Sil')->icon(Heroicon::OutlinedTrash)->color('danger')
                        ->requiresConfirmation()
                        ->action(function (Category $record): void {
                            try {
                                resolve(CategoryActions::class)->delete($record);
                                Notification::make()->title('Kategori silindi')->success()->send();
                            } catch (CatalogRuleViolation $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();
                            }
                        }),
                ]),
            ]);
    }

    /** @return array<int, string> */
    private static function parentOptions(?Category $record): array
    {
        $exclude = $record instanceof Category ? Category::query()->whereDescendantOrSelf($record)->pluck('id')->all() : [];

        return Category::indentedOptions(array_values(array_map(intval(...), $exclude)));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCategories::route('/'),
            'create' => CreateCategory::route('/create'),
            'edit' => EditCategory::route('/{record}/edit'),
        ];
    }
}
