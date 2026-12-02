<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Products\RelationManagers;

use App\Domain\Catalog\Actions\DeleteVariantAction;
use App\Domain\Catalog\Actions\GenerateVariantsAction;
use App\Domain\Catalog\Actions\RecordStockMovementAction;
use App\Domain\Catalog\Actions\RefreshProductAggregatesAction;
use App\Domain\Catalog\Actions\UpdateVariantPricingAction;
use App\Domain\Catalog\Enums\StockMovementType;
use App\Domain\Catalog\Exceptions\CatalogRuleViolation;
use App\Domain\Catalog\Exceptions\InsufficientStockException;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Filament\Forms\MoneyInput;
use App\Filament\Support\Admin;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Varyant yönetimi. Fiyat ve stok değişiklikleri Action'lardan geçer
 * (fiyat geçmişi ve stok hareketi kaydı için) — satır içi düzenleme yok.
 */
class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    protected static ?string $title = 'Varyantlar';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('optionValues'))
            ->defaultSort('position')
            ->columns([
                TextColumn::make('options')->label('Seçenek')->state(fn (ProductVariant $record): string => $record->optionLabel()),
                TextColumn::make('sku')->label('SKU')->copyable()->searchable(),
                TextColumn::make('price')->label('Fiyat')->formatStateUsing(fn (ProductVariant $record): string => $record->price->format()),
                TextColumn::make('effective')->label('Satış fiyatı')
                    ->state(fn (ProductVariant $record): string => $record->pricing()->effective()->format())
                    ->color(fn (ProductVariant $record): ?string => $record->pricing()->isOnSale() ? 'success' : null)
                    ->description(fn (ProductVariant $record): ?string => $record->pricing()->isOnSale() ? '%'.$record->pricing()->discountPercent().' indirim' : null),
                TextColumn::make('stock_quantity')->label('Stok')->badge()
                    ->color(fn (ProductVariant $record): string => ! $record->track_stock ? 'gray' : ($record->stock_quantity <= 0 ? 'danger' : ($record->stock_quantity <= $record->lowStockThreshold() ? 'warning' : 'success')))
                    ->formatStateUsing(fn (ProductVariant $record): string => $record->track_stock ? (string) $record->stock_quantity : 'Takipsiz'),
                IconColumn::make('is_default')->label('Varsayılan')->boolean(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->headerActions([
                Action::make('generate')->label('Varyant oluştur')->icon(Heroicon::OutlinedSquaresPlus)
                    ->modalDescription('Seçtiğiniz değerlerin tüm kombinasyonları oluşturulur. Var olanlar atlanır.')
                    ->schema(fn (): array => $this->generatorFields())
                    ->action(function (array $data): void {
                        $axes = [];
                        foreach ((array) ($data['axes'] ?? []) as $attributeId => $valueIds) {
                            $axes[(int) $attributeId] = array_values(array_map(intval(...), (array) $valueIds));
                        }

                        $this->guard(function () use ($axes, $data): void {
                            /** @var Product $product */
                            $product = $this->getOwnerRecord();
                            $count = resolve(GenerateVariantsAction::class)->handle($product, $axes, MoneyInput::fromInput($data['price']), (int) ($data['stock'] ?? 0), Admin::user());
                            Notification::make()->title("{$count} varyant oluşturuldu")->success()->send();
                        });
                    }),
            ])
            ->recordActions([
                Action::make('pricing')->label('Fiyat')->icon(Heroicon::OutlinedBanknotes)
                    ->fillForm(fn (ProductVariant $record): array => [
                        'price' => MoneyInput::toInput($record->price),
                        'sale_price' => MoneyInput::toInput($record->sale_price),
                        'sale_starts_at' => $record->sale_starts_at,
                        'sale_ends_at' => $record->sale_ends_at,
                    ])
                    ->schema([
                        Grid::make(2)->schema([
                            MoneyInput::make('price')->label('Liste fiyatı')->required()->dehydrateStateUsing(fn ($s) => $s),
                            MoneyInput::make('sale_price')->label('İndirimli fiyat')->dehydrateStateUsing(fn ($s) => $s),
                            DateTimePicker::make('sale_starts_at')->label('İndirim başlangıcı'),
                            DateTimePicker::make('sale_ends_at')->label('İndirim bitişi'),
                        ]),
                    ])
                    ->action(fn (ProductVariant $record, array $data) => $this->guard(fn () => resolve(UpdateVariantPricingAction::class)->handle(
                        $record,
                        MoneyInput::fromInput($data['price']),
                        MoneyInput::fromInput($data['sale_price'] ?? null),
                        isset($data['sale_starts_at']) ? Date::parse($data['sale_starts_at']) : null,
                        isset($data['sale_ends_at']) ? Date::parse($data['sale_ends_at']) : null,
                        Admin::user(),
                    ), 'Fiyat güncellendi')),
                Action::make('stock')->label('Stok düzelt')->icon(Heroicon::OutlinedArchiveBox)
                    ->schema([
                        Radio::make('mode')->label('İşlem')->options(['add' => 'Stok girişi (+)', 'remove' => 'Stok çıkışı (−)', 'set' => 'Sayım (yeni miktar)'])
                            ->default('add')->required()->inline(),
                        TextInput::make('quantity')->label('Miktar')->integer()->minValue(0)->required(),
                        TextInput::make('reason')->label('Neden')->maxLength(255)->placeholder('Örn. tedarikçiden geldi, sayım farkı'),
                    ])
                    ->action(fn (ProductVariant $record, array $data) => $this->guard(function () use ($record, $data): void {
                        $qty = (int) $data['quantity'];
                        $action = resolve(RecordStockMovementAction::class);
                        match ($data['mode']) {
                            'add' => $action->handle($record, $qty, StockMovementType::Restock, $data['reason'] ?? null, Admin::user()),
                            'remove' => $action->handle($record, -$qty, StockMovementType::Adjustment, $data['reason'] ?? null, Admin::user()),
                            'set' => $action->setLevel($record, $qty, $data['reason'] ?? null, Admin::user()),
                            default => null,
                        };
                    }, 'Stok güncellendi')),
                ActionGroup::make([
                    Action::make('details')->label('Ayrıntılar')->icon(Heroicon::OutlinedPencilSquare)
                        ->fillForm(fn (ProductVariant $record): array => $record->only(['sku', 'barcode', 'weight_grams', 'low_stock_threshold', 'track_stock', 'allow_backorder', 'is_active']))
                        ->schema([
                            Grid::make(2)->schema([
                                TextInput::make('sku')->label('SKU')->required()->maxLength(64)
                                    ->unique(ProductVariant::class, 'sku', ignoreRecord: true),
                                TextInput::make('barcode')->label('Barkod')->maxLength(64),
                                TextInput::make('weight_grams')->label('Ağırlık (gr)')->integer()->minValue(0),
                                TextInput::make('low_stock_threshold')->label('Düşük stok eşiği')->integer()->minValue(0),
                                Toggle::make('track_stock')->label('Stok takibi'),
                                Toggle::make('allow_backorder')->label('Ön sipariş'),
                                Toggle::make('is_active')->label('Aktif'),
                            ]),
                        ])
                        ->action(fn (ProductVariant $record, array $data) => $this->guard(function () use ($record, $data): void {
                            $record->update($data);
                            resolve(RefreshProductAggregatesAction::class)->handle($record->product);
                        }, 'Kaydedildi')),
                    Action::make('makeDefault')->label('Varsayılan yap')->icon(Heroicon::OutlinedStar)
                        ->visible(fn (ProductVariant $record): bool => ! $record->is_default)
                        ->action(function (ProductVariant $record): void {
                            ProductVariant::query()->where('product_id', $record->product_id)->update(['is_default' => false]);
                            $record->update(['is_default' => true, 'is_active' => true]);
                        }),
                    Action::make('delete')->label('Sil')->icon(Heroicon::OutlinedTrash)->color('danger')->requiresConfirmation()
                        ->action(fn (ProductVariant $record) => $this->guard(fn () => resolve(DeleteVariantAction::class)->handle($record), 'Varyant silindi')),
                ]),
            ]);
    }

    /** @return list<mixed> */
    private function generatorFields(): array
    {
        $fields = [];

        foreach (Attribute::query()->where('is_variant_option', true)->orderBy('position')->with('values')->get() as $attribute) {
            $fields[] = CheckboxList::make("axes.{$attribute->id}")
                ->label((string) $attribute->getTranslation('name', app()->getLocale()))
                ->options($attribute->values->mapWithKeys(fn (AttributeValue $v): array => [$v->id => (string) $v->getTranslation('value', app()->getLocale())])->all())
                ->columns(4)->bulkToggleable();
        }

        if ($fields === []) {
            return [Placeholder::make('none')->hiddenLabel()
                ->content('Önce "Özellikler" ekranında "Varyant ekseni olabilir" işaretli bir seçim özelliği tanımlayın.')];
        }

        return [
            ...$fields,
            Grid::make(2)->schema([
                MoneyInput::make('price')->label('Varsayılan fiyat')->required()->dehydrateStateUsing(fn ($s) => $s),
                TextInput::make('stock')->label('Her varyant için başlangıç stoğu')->integer()->minValue(0)->default(0),
            ]),
        ];
    }

    private function guard(callable $callback, ?string $success = null): void
    {
        try {
            $callback();

            if ($success !== null) {
                Notification::make()->title($success)->success()->send();
            }
        } catch (CatalogRuleViolation|InsufficientStockException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('İşlem tamamlanamadı')->danger()->send();
        }
    }
}
