<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Products;

use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Exceptions\CatalogRuleViolation;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Filament\Resources\Catalog\Products\Pages\CreateProduct;
use App\Filament\Resources\Catalog\Products\Pages\EditProduct;
use App\Filament\Resources\Catalog\Products\Pages\ListProducts;
use App\Filament\Resources\Catalog\Products\RelationManagers\StockMovementsRelationManager;
use App\Filament\Resources\Catalog\Products\RelationManagers\VariantsRelationManager;
use App\Filament\Resources\Catalog\Products\Schemas\ProductForm;
use App\Filament\Support\NavigationGroup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Catalog;

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'Ürün';

    protected static ?string $pluralModelLabel = 'Ürünler';

    protected static ?string $slug = 'urunler';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return ProductForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['primaryCategory', 'defaultVariant'])->withSum('variants as stock_total', 'stock_quantity'))
            ->columns([
                SpatieMediaLibraryImageColumn::make('gallery')->label('')->collection('gallery')->conversion('thumb')->limit(1)->square(),
                TextColumn::make('name')->label('Ürün')->wrap()
                    ->description(fn (Product $record): ?string => $record->defaultVariant?->sku)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q
                        ->where('search_text', 'like', '%'.mb_strtolower($search, 'UTF-8').'%')
                        ->orWhere('name', 'like', "%{$search}%"))),
                TextColumn::make('min_price')->label('Fiyat')->sortable()
                    ->formatStateUsing(fn (Product $record): string => $record->min_price === null ? '—'
                        : ($record->max_price && ! $record->max_price->equals($record->min_price)
                            ? $record->min_price->format().' – '.$record->max_price->format()
                            : $record->min_price->format())),
                TextColumn::make('stock_total')->label('Stok')->badge()
                    ->color(fn (mixed $state): string => (int) $state <= 0 ? 'danger' : ((int) $state <= 3 ? 'warning' : 'success')),
                TextColumn::make('status')->label('Durum')->badge(),
                TextColumn::make('primaryCategory.name')->label('Kategori')->toggleable(),
                IconColumn::make('is_featured')->label('Vitrin')->boolean()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Durum')->options(ProductStatus::class),
                SelectFilter::make('category')->label('Kategori')
                    ->options(fn (): array => ProductForm::categoryOptions())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('categories', fn (Builder $q) => $q->whereIn('categories.id', Category::query()->whereDescendantOrSelf((int) $data['value'])->pluck('id')))
                        : $query),
                SelectFilter::make('brand_id')->label('Marka')->relationship('brand', 'name'),
                TernaryFilter::make('in_stock')->label('Stokta'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    Action::make('publish')->label('Yayınla')->icon(Heroicon::OutlinedEye)->color('success')
                        ->visible(fn (Product $record): bool => $record->status !== ProductStatus::Published)
                        ->action(fn (Product $record) => self::publish($record)),
                    Action::make('unpublish')->label('Yayından kaldır')->icon(Heroicon::OutlinedEyeSlash)
                        ->visible(fn (Product $record): bool => $record->status === ProductStatus::Published)
                        ->action(fn (Product $record) => resolve(PublishProductAction::class)->unpublish($record)),
                    DeleteAction::make()->label('Çöpe at'),
                ]),
            ])
            ->toolbarActions([
                BulkAction::make('publish')->label('Yayınla')->icon(Heroicon::OutlinedEye)
                    ->action(fn (Collection $records) => $records->each(fn (mixed $p) => $p instanceof Product ? self::publish($p) : null)),
                BulkAction::make('archive')->label('Arşivle')->icon(Heroicon::OutlinedArchiveBox)->requiresConfirmation()
                    ->action(fn (Collection $records) => $records->each(fn (mixed $p) => $p instanceof Product ? resolve(PublishProductAction::class)->unpublish($p, ProductStatus::Archived) : null)),
            ]);
    }

    public static function publish(Product $product): void
    {
        try {
            resolve(PublishProductAction::class)->handle($product);
            Notification::make()->title('Yayınlandı: '.$product->getTranslation('name', app()->getLocale()))->success()->send();
        } catch (CatalogRuleViolation $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getRelations(): array
    {
        return [VariantsRelationManager::class, StockMovementsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
