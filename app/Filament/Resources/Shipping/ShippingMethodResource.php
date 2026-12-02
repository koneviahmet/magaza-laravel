<?php

declare(strict_types=1);

namespace App\Filament\Resources\Shipping;

use App\Domain\Shared\Models\Province;
use App\Domain\Shipping\Enums\ShippingCalculatorType;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\Shipping\Pages\ManageShippingMethods;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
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
use Filament\Tables\Table;
use UnitEnum;

/** Kargo yöntemleri. Tutarlar formda TL, veritabanında kuruş. */
class ShippingMethodResource extends Resource
{
    protected static ?string $model = ShippingMethod::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'Kargo yöntemi';

    protected static ?string $pluralModelLabel = 'Kargo yöntemleri';

    protected static ?string $slug = 'kargo-yontemleri';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageSettings->value);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Ad')->required()->maxLength(80),
            Select::make('carrier')->label('Kargo firması')->options(['yurtici' => 'Yurtiçi', 'aras' => 'Aras', 'mng' => 'MNG', 'surat' => 'Sürat', 'hepsijet' => 'HepsiJet', 'ptt' => 'PTT'])->placeholder('—'),
            Textarea::make('description')->label('Açıklama')->rows(2)->maxLength(200)->columnSpanFull(),
            Select::make('calculator')->label('Ücret hesaplama')->options(ShippingCalculatorType::class)->required()->live(),
            MoneyInput::make('free_over_amount')->label('Bu tutar ve üzeri ücretsiz'),
            Section::make('Ücret')->columnSpanFull()->schema([
                MoneyInput::make('config.amount')->label('Kargo ücreti (KDV dahil)')->required()
                    ->visible(fn (Get $get): bool => self::is($get, ShippingCalculatorType::Flat)),
                Repeater::make('config.brackets')->label('Ağırlık kademeleri')
                    ->visible(fn (Get $get): bool => self::is($get, ShippingCalculatorType::Weight))
                    ->schema([
                        TextInput::make('max_grams')->label('En fazla (gr)')->integer()->minValue(1)->required(),
                        MoneyInput::make('amount')->label('Ücret')->required(),
                    ])->columns(2)->defaultItems(1),
                MoneyInput::make('config.per_extra_kg')->label('Son kademeden sonra her ek kg')
                    ->visible(fn (Get $get): bool => self::is($get, ShippingCalculatorType::Weight)),
                MoneyInput::make('config.default')->label('Varsayılan ücret')->required()
                    ->visible(fn (Get $get): bool => self::is($get, ShippingCalculatorType::Region)),
                Repeater::make('config.province_prices')->label('İle özel ücret')
                    ->visible(fn (Get $get): bool => self::is($get, ShippingCalculatorType::Region))
                    ->schema([
                        Select::make('province_id')->label('İl')->options(fn (): array => Province::options())->searchable()->required(),
                        MoneyInput::make('amount')->label('Ücret')->required(),
                    ])->columns(2)->defaultItems(0),
            ]),
            Grid::make(4)->columnSpanFull()->schema([
                TextInput::make('estimated_days_min')->label('Tahmini en az (gün)')->integer()->minValue(0)->maxValue(60),
                TextInput::make('estimated_days_max')->label('Tahmini en çok (gün)')->integer()->minValue(0)->maxValue(60),
                TextInput::make('vat_rate')->label('KDV (%)')->integer()->minValue(0)->maxValue(100)->default(20),
                TextInput::make('sort_order')->label('Sıra')->integer()->default(0),
            ]),
            Select::make('allowed_province_ids')->label('Yalnızca şu illere (boş = tümü)')->multiple()->options(fn (): array => Province::options())->searchable(),
            Grid::make(2)->schema([
                Toggle::make('supports_cod')->label('Kapıda ödemeyle kullanılabilir')->default(true),
                Toggle::make('is_active')->label('Aktif')->default(true),
            ]),
        ]);
    }

    private static function is(Get $get, ShippingCalculatorType $type): bool
    {
        $value = $get('calculator');

        return $value === $type || $value === $type->value;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort_order')->reorderable('sort_order')
            ->columns([
                TextColumn::make('name')->label('Ad'),
                TextColumn::make('calculator')->label('Hesaplama')->badge(),
                TextColumn::make('free_over_amount')->label('Ücretsiz eşiği')->formatStateUsing(fn ($state) => $state?->format())->placeholder('—'),
                TextColumn::make('estimate')->label('Süre')->state(fn (ShippingMethod $r): ?string => $r->estimateLabel()),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([EditAction::make()->mutateRecordDataUsing(fn (array $data): array => self::toForm($data))->mutateDataUsing(fn (array $data): array => self::fromForm($data))]);
    }

    /**
     * Form → veritabanı: TL tutarlar kuruşa (int), il fiyatları config.provinces'e.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fromForm(array $data): array
    {
        $kurus = fn (mixed $m): ?int => $m === null ? null : (int) MoneyInput::fromInput($m)?->amount;
        $config = (array) ($data['config'] ?? []);
        $clean = [];

        foreach (['amount', 'default', 'per_extra_kg'] as $key) {
            if (isset($config[$key])) {
                $clean[$key] = $kurus($config[$key]);
            }
        }
        if (isset($config['brackets'])) {
            $clean['brackets'] = array_values(array_map(fn (array $b): array => ['max_grams' => (int) $b['max_grams'], 'amount' => $kurus($b['amount'])], (array) $config['brackets']));
        }
        if (isset($config['province_prices'])) {
            $clean['provinces'] = collect((array) $config['province_prices'])->mapWithKeys(fn (array $p): array => [(string) (int) $p['province_id'] => $kurus($p['amount'])])->all();
        }

        $data['config'] = $clean;
        $data['allowed_province_ids'] = array_values(array_map(intval(...), (array) ($data['allowed_province_ids'] ?? []))) ?: null;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toForm(array $data): array
    {
        $config = (array) ($data['config'] ?? []);
        $tl = fn (mixed $k): ?string => $k === null ? null : MoneyInput::toInput((int) $k);

        // Money nesneleri Livewire durumuna giremez: metne çevir.
        foreach (['free_over_amount', 'min_order_amount', 'max_order_amount'] as $key) {
            $data[$key] = MoneyInput::toInput($data[$key] ?? null);
        }

        $data['config'] = [
            'amount' => $tl($config['amount'] ?? null),
            'default' => $tl($config['default'] ?? null),
            'per_extra_kg' => $tl($config['per_extra_kg'] ?? null),
            'brackets' => array_map(fn (array $b): array => ['max_grams' => $b['max_grams'], 'amount' => $tl($b['amount'])], (array) ($config['brackets'] ?? [])),
            'province_prices' => array_map(fn ($id, $amount): array => ['province_id' => (int) $id, 'amount' => $tl($amount)], array_keys((array) ($config['provinces'] ?? [])), (array) ($config['provinces'] ?? [])),
        ];

        return $data;
    }

    public static function getPages(): array
    {
        return ['index' => ManageShippingMethods::route('/')];
    }
}
