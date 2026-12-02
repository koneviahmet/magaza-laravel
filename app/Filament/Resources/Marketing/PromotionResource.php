<?php

declare(strict_types=1);

namespace App\Filament\Resources\Marketing;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Promotion\Engine\Rule;
use App\Domain\Promotion\Enums\ActionType;
use App\Domain\Promotion\Enums\PromotionType;
use App\Domain\Promotion\Models\Promotion;
use App\Domain\Shared\ValueObjects\Money;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\Marketing\Pages\CreatePromotion;
use App\Filament\Resources\Marketing\Pages\EditPromotion;
use App\Filament\Resources\Marketing\Pages\ListPromotions;
use App\Filament\Resources\Marketing\RelationManagers\CouponsRelationManager;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Kampanya ve kuponlar. Kaydetme `SavePromotionAction` ile (tipe göre ayar doğrulaması). */
class PromotionResource extends Resource
{
    protected static ?string $model = Promotion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Marketing;

    protected static ?string $modelLabel = 'Kampanya';

    protected static ?string $pluralModelLabel = 'Kampanya ve kuponlar';

    protected static ?string $slug = 'kampanyalar';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManagePromotions->value);
    }

    public static function form(Schema $schema): Schema
    {
        $is = fn (Get $get, ActionType ...$types): bool => in_array(
            $get('action_type') instanceof ActionType ? $get('action_type') : ActionType::tryFrom((string) $get('action_type')), $types, true);

        return $schema->columns(2)->components([
            Section::make('Genel')->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label('Ad (panelde)')->required()->maxLength(120),
                TextInput::make('label')->label('Sepette görünen ad')->required()->maxLength(120)->placeholder('Örn. Yaz indirimi %15'),
                Select::make('type')->label('Tür')->options(PromotionType::class)->required()->default(PromotionType::Coupon)
                    ->helperText('Otomatik kampanya koşulu sağlayan her sepete uygulanır; kupon kodla.'),
                Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
                DateTimePicker::make('starts_at')->label('Başlangıç')->seconds(false),
                DateTimePicker::make('ends_at')->label('Bitiş')->seconds(false),
                Textarea::make('description')->label('Kampanya koşulları (müşteriye gösterilir)')->rows(2)->maxLength(2000)->columnSpanFull(),
                Toggle::make('is_public')->label('Sitede göster')->inline(false)->live()
                    ->helperText('Kampanyalar sayfasında listelenir; otomatik kampanyalarda kapsamdaki ürünlere rozet eklenir.'),
                TextInput::make('slug')->label('Sayfa adresi')->prefix('/kampanya/')->maxLength(140)->regex('/^[a-z0-9-]*$/')
                    ->helperText('Boş bırakılırsa görünen addan üretilir.')->visible(fn (Get $get): bool => (bool) $get('is_public')),
            ]),
            Section::make('İndirim')->columns(3)->columnSpanFull()->schema([
                Select::make('action_type')->label('İndirim türü')->options(ActionType::class)->required()->live()->columnSpanFull(),
                TextInput::make('action_config.percent')->label('Yüzde')->integer()->minValue(1)->maxValue(100)->suffix('%')->required()
                    ->visible(fn (Get $get): bool => $is($get, ActionType::PercentageOff, ActionType::NthItemDiscount)),
                MoneyInput::make('action_config.amount')->label('Tutar (KDV dahil)')->required()
                    ->visible(fn (Get $get): bool => $is($get, ActionType::FixedAmountOff)),
                TextInput::make('action_config.buy')->label('Al (adet)')->integer()->minValue(2)->required()
                    ->visible(fn (Get $get): bool => $is($get, ActionType::BuyXPayY)),
                TextInput::make('action_config.pay')->label('Öde (adet)')->integer()->minValue(1)->required()
                    ->visible(fn (Get $get): bool => $is($get, ActionType::BuyXPayY))->helperText('Her grupta en ucuz ürünler bedava.'),
                TextInput::make('action_config.nth')->label('Kaçıncı ürün')->integer()->minValue(2)->required()
                    ->visible(fn (Get $get): bool => $is($get, ActionType::NthItemDiscount))->helperText('İndirim en ucuz ürünlere uygulanır.'),
                ...self::tierFields($is),
                MoneyInput::make('max_discount_amount')->label('En fazla indirim'),
            ]),
            Section::make('Koşullar ve kapsam')->columns(3)->columnSpanFull()->schema([
                MoneyInput::make('min_subtotal')->label('En az sepet tutarı'),
                TextInput::make('min_quantity')->label('En az ürün adedi (kapsamdaki)')->integer()->minValue(1),
                Toggle::make('first_order_only')->label('Yalnızca ilk sipariş')->inline(false),
                Select::make('category_ids')->label('Kategoriler (boş = tümü)')->multiple()->searchable()
                    ->options(fn (): array => Category::query()->orderBy('_lft')->get()->mapWithKeys(fn (Category $c): array => [$c->id => (string) $c->getTranslation('name', 'tr')])->all()),
                Select::make('brand_ids')->label('Markalar')->multiple()->searchable()
                    ->options(fn (): array => Brand::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('product_ids')->label('Ürünler')->multiple()->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => Product::query()->where('name->tr', 'like', "%{$search}%")->limit(30)->get()->mapWithKeys(fn (Product $p): array => [$p->id => (string) $p->getTranslation('name', 'tr')])->all())
                    ->getOptionLabelsUsing(fn (array $values): array => Product::query()->whereKey($values)->get()->mapWithKeys(fn (Product $p): array => [$p->id => (string) $p->getTranslation('name', 'tr')])->all()),
                Toggle::make('exclude_sale_items')->label('Zaten indirimli ürünler hariç')->inline(false),
            ]),
            Section::make('Birleşme ve limitler')->columns(3)->columnSpanFull()->schema([
                TextInput::make('priority')->label('Öncelik (küçük önce)')->integer()->minValue(0)->maxValue(1000)->default(100),
                Toggle::make('is_exclusive')->label('Diğer indirimlerle birleşmez')->inline(false)
                    ->helperText('Birleşmeyen indirimlerde müşteriye en avantajlı seçenek uygulanır.'),
                TextInput::make('usage_limit')->label('Toplam kullanım sınırı')->integer()->minValue(1),
                TextInput::make('usage_limit_per_customer')->label('Müşteri başı sınır')->integer()->minValue(1),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->withCount('coupons'))
            ->columns([
                TextColumn::make('name')->label('Ad')->searchable()->description(fn (Promotion $r): string => $r->label),
                TextColumn::make('type')->label('Tür')->badge(),
                TextColumn::make('action_type')->label('İndirim'),
                TextColumn::make('coupons_count')->label('Kupon'),
                TextColumn::make('usage')->label('Kullanım')->state(fn (Promotion $r): string => $r->usage_count.($r->usage_limit ? " / {$r->usage_limit}" : '')),
                TextColumn::make('period')->label('Tarih')->state(fn (Promotion $r): string => ($r->starts_at?->format('d.m.Y') ?? '…').' – '.($r->ends_at?->format('d.m.Y') ?? '…')),
                IconColumn::make('running')->label('Yayında')->boolean()->state(fn (Promotion $r): bool => $r->isRunning()),
            ])
            ->filters([SelectFilter::make('type')->label('Tür')->options(PromotionType::class)])
            ->recordActions([EditAction::make()]);
    }

    /**
     * Kademeli indirim: en fazla 5 kademe (tutar → yüzde). Boş bırakılan kademe yok sayılır.
     *
     * @param  callable(Get, ActionType...): bool  $is
     * @return list<Grid>
     */
    private static function tierFields(callable $is): array
    {
        $fields = [];
        for ($i = 1; $i <= Rule::MAX_TIERS; $i++) {
            $fields[] = Grid::make(2)->columnSpanFull()
                ->visible(fn (Get $get): bool => $is($get, ActionType::TieredPercentage))
                ->schema([
                    MoneyInput::make("action_config.tier{$i}_min")->label("{$i}. kademe: sepet tutarı ve üzeri")->required($i === 1),
                    TextInput::make("action_config.tier{$i}_percent")->label('İndirim')->integer()->minValue(1)->maxValue(100)->suffix('%')->required($i === 1),
                ]);
        }

        return $fields;
    }

    /**
     * Veritabanı → form (kuruş → "1.299,90").
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toForm(array $data): array
    {
        foreach (self::moneyConfigKeys() as $key) {
            if (isset($data['action_config'][$key])) {
                $data['action_config'][$key] = MoneyInput::toInput((int) $data['action_config'][$key]);
            }
        }

        return $data;
    }

    /**
     * Form → veritabanı.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fromForm(array $data): array
    {
        foreach (self::moneyConfigKeys() as $key) {
            if (array_key_exists($key, (array) ($data['action_config'] ?? []))) {
                $amount = $data['action_config'][$key];
                // MoneyInput alanı Money olarak gelir; aksi halde (programatik) kuruş tamsayısı.
                $data['action_config'][$key] = $amount instanceof Money ? $amount->amount : (int) $amount;
            }
        }

        return $data;
    }

    /** @return list<string> action_config içinde kuruş tutan anahtarlar */
    private static function moneyConfigKeys(): array
    {
        return ['amount', ...array_map(fn (int $i): string => "tier{$i}_min", range(1, Rule::MAX_TIERS))];
    }

    public static function getRelations(): array
    {
        return [CouponsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPromotions::route('/'),
            'create' => CreatePromotion::route('/yeni'),
            'edit' => EditPromotion::route('/{record}/duzenle'),
        ];
    }
}
