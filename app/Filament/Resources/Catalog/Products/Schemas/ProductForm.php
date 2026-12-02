<?php

declare(strict_types=1);

namespace App\Filament\Resources\Catalog\Products\Schemas;

use App\Domain\Catalog\Actions\SyncProductRelationsAction;
use App\Domain\Catalog\Enums\AttributeType;
use App\Domain\Catalog\Enums\ProductRelationType;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Badge;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Filament\Forms\MoneyInput;
use App\Settings\CommerceSettings;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make('Genel')->schema([
                    Grid::make(2)->schema([
                        TextInput::make('name')->label('Ürün adı')->required()->maxLength(190),
                        TextInput::make('slug')->label('Adres (slug)')->maxLength(191)->helperText('Boş bırakılırsa addan üretilir.'),
                    ]),
                    Textarea::make('short_description')->label('Kısa açıklama')->rows(2)->maxLength(300),
                    RichEditor::make('description')->label('Açıklama')
                        ->toolbarButtons(['bold', 'italic', 'underline', 'link', 'h2', 'h3', 'bulletList', 'orderedList', 'blockquote']),
                ]),

                Tab::make('Fiyat ve stok')->schema([
                    Placeholder::make('variants_info')->hiddenLabel()
                        ->content('Bu ürünün varyantları var: fiyat ve stok aşağıdaki "Varyantlar" tablosundan yönetilir.')
                        ->visible(fn (?Product $record): bool => (bool) $record?->has_variants),
                    Grid::make(3)->hidden(fn (?Product $record): bool => (bool) $record?->has_variants)->schema([
                        MoneyInput::make('default_variant.price')->label('Fiyat')->required(fn (?Product $record): bool => ! $record?->has_variants),
                        MoneyInput::make('default_variant.sale_price')->label('İndirimli fiyat'),
                        TextInput::make('default_variant.sku')->label('Stok kodu (SKU)')->maxLength(64)->helperText('Boşsa otomatik üretilir.'),
                        DateTimePicker::make('default_variant.sale_starts_at')->label('İndirim başlangıcı'),
                        DateTimePicker::make('default_variant.sale_ends_at')->label('İndirim bitişi')->after('default_variant.sale_starts_at'),
                        TextInput::make('default_variant.barcode')->label('Barkod')->maxLength(64),
                        TextInput::make('default_variant.stock')->label('Başlangıç stoğu')->integer()->minValue(0)->default(0)
                            ->visibleOn('create'),
                        Placeholder::make('current_stock')->label('Mevcut stok')
                            ->content(fn (?Product $record): string => self::stockLabel($record))
                            ->visibleOn('edit'),
                        TextInput::make('default_variant.weight_grams')->label('Ağırlık (gr)')->integer()->minValue(0),
                        TextInput::make('default_variant.low_stock_threshold')->label('Düşük stok eşiği')->integer()->minValue(0)->placeholder('Ayardaki varsayılan'),
                        Toggle::make('default_variant.track_stock')->label('Stok takibi')->default(true)->inline(false),
                        Toggle::make('default_variant.allow_backorder')->label('Stok yokken ön siparişe izin ver')->live()->inline(false),
                        DatePicker::make('default_variant.backorder_available_at')->label('Tahmini tedarik tarihi')
                            ->visible(fn (Get $get): bool => (bool) $get('default_variant.allow_backorder')),
                    ]),
                ]),

                Tab::make('Düzen')->columns(2)->schema([
                    Select::make('categories')->label('Kategoriler')->multiple()
                        ->options(fn (): array => self::categoryOptions())->searchable(),
                    Select::make('primary_category_id')->label('Ana kategori')
                        ->options(fn (): array => self::categoryOptions())->searchable()
                        ->helperText('Sayfa yolunda (breadcrumb) görünür.'),
                    Select::make('brand_id')->label('Marka')->relationship('brand', 'name')->searchable()->preload(),
                    Select::make('vat_rate')->label('KDV oranı')
                        ->options(fn (): array => collect(resolve(CommerceSettings::class)->vat_rates)->mapWithKeys(fn ($r): array => [(int) $r => '%'.(int) $r])->all())
                        ->default(fn (): int => resolve(CommerceSettings::class)->default_vat_rate)->required(),
                    Select::make('badges')->label('Rozetler')->multiple()->relationship('badges', 'code')
                        ->getOptionLabelFromRecordUsing(fn (Badge $record): string => (string) $record->getTranslation('name', app()->getLocale()))
                        ->preload(),
                    Toggle::make('is_featured')->label('Ana sayfada öne çıkar')->inline(false),
                ]),

                Tab::make('Özellikler')->schema(fn (): array => self::attributeFields()),

                Tab::make('Görseller')->schema([
                    SpatieMediaLibraryFileUpload::make('gallery')->label('Ürün görselleri')->collection('gallery')
                        ->multiple()->reorderable()->image()->imageEditor()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(8192)->maxFiles(20)
                        ->helperText('İlk görsel ana görseldir. Sürükleyerek sıralayın.'),
                    TextInput::make('video_url')->label('Video (YouTube / Vimeo)')->url()->maxLength(255)
                        ->regex('#^https://(www\.)?(youtube\.com|youtu\.be|vimeo\.com|player\.vimeo\.com)/#')
                        ->validationMessages(['regex' => 'Yalnızca https YouTube veya Vimeo bağlantısı.']),
                ]),

                Tab::make('İlişkili ürünler')->schema([
                    self::relationSelect(ProductRelationType::Related, 'Ürün sayfasının altında gösterilir. Boşsa aynı kategoriden ürünler gösterilir.'),
                    self::relationSelect(ProductRelationType::CrossSell, 'Bu ürün sepetteyken "Bunlarla birlikte iyi gider" alanında önerilir (püskül, kutu…).'),
                    self::relationSelect(ProductRelationType::UpSell, 'Ürün sayfasında "Bir üst model" olarak önerilir.'),
                ]),

                Tab::make('SEO')->schema([
                    TextInput::make('meta_title')->label('SEO başlığı')->maxLength(70),
                    Textarea::make('meta_description')->label('SEO açıklaması')->rows(2)->maxLength(160),
                ]),

                Tab::make('Yayın')->columns(2)->schema([
                    Select::make('status')->label('Durum')->options(ProductStatus::class)->default(ProductStatus::Draft)->required()
                        ->helperText('Yayınlarken fiyat ve aktif varyant kontrol edilir.'),
                    DateTimePicker::make('published_at')->label('Yayın tarihi')->helperText('İleri bir tarih seçerseniz o an yayına girer.'),
                ]),
            ]),
        ]);
    }

    private static function stockLabel(?Product $record): string
    {
        $stock = $record?->defaultVariant !== null ? $record->defaultVariant->stock_quantity : 0;

        return $stock.' adet — değiştirmek için "Varyantlar" tablosunda "Stok düzelt"i kullanın.';
    }

    /** @return array<int, string> */
    public static function categoryOptions(): array
    {
        return Category::indentedOptions();
    }

    /** @return list<Component|Field> */
    private static function attributeFields(): array
    {
        $fields = [];

        foreach (Attribute::query()->where('is_variant_option', false)->orderBy('position')->with('values')->get() as $attribute) {
            $label = $attribute->getTranslation('name', app()->getLocale()).($attribute->unit ? " ({$attribute->unit})" : '');
            $name = "attrs.{$attribute->id}";
            $options = fn (): array => $attribute->values->mapWithKeys(fn (AttributeValue $v): array => [$v->id => (string) $v->getTranslation('value', app()->getLocale())])->all();

            $fields[] = match ($attribute->type) {
                AttributeType::Select => Select::make($name)->label($label)->options($options),
                AttributeType::Multiselect => Select::make($name)->label($label)->options($options)->multiple(),
                AttributeType::Number => TextInput::make($name)->label($label)->numeric(),
                AttributeType::Text => TextInput::make($name)->label($label)->maxLength(255),
                AttributeType::Boolean => Toggle::make($name)->label($label)->inline(false),
            };
        }

        return [Section::make()->columns(3)->schema($fields === [] ? [Placeholder::make('none')->hiddenLabel()->content('Henüz özellik tanımlanmamış.')] : $fields)];
    }

    /** Sıra = seçim sırası. Arama ad ve SKU üzerinden, en fazla 20 sonuç. */
    private static function relationSelect(ProductRelationType $type, string $help): Select
    {
        return Select::make('relations.'.$type->value)->label($type->getLabel())->multiple()->searchable()
            ->maxItems(SyncProductRelationsAction::MAX_PER_TYPE)->helperText($help)
            ->getSearchResultsUsing(fn (string $search, ?Product $record): array => Product::query()
                ->when($record instanceof Product, fn ($q) => $q->whereKeyNot($record->id))
                ->where(fn ($q) => $q->where('search_text', 'like', '%'.mb_strtolower($search).'%')
                    ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', mb_strtoupper($search).'%')))
                ->limit(20)->get()->mapWithKeys(fn (Product $p): array => [$p->id => (string) $p->getTranslation('name', app()->getLocale())])->all())
            ->getOptionLabelsUsing(fn (array $values): array => Product::query()->whereKey($values)->get()
                ->mapWithKeys(fn (Product $p): array => [$p->id => (string) $p->getTranslation('name', app()->getLocale())])->all());
    }
}
