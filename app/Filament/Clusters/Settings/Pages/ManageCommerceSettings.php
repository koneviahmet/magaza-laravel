<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Domain\Catalog\Models\Product;
use App\Domain\Shared\Enums\Currency;
use App\Settings\CommerceSettings;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ManageCommerceSettings extends StoreSettingsPage
{
    protected static string $settings = CommerceSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Ticari';

    protected static ?string $title = 'Ticari ayarlar';

    protected static ?string $slug = 'ticari';

    protected static ?int $navigationSort = 2;

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Para birimi ve KDV')->columns(2)->columnSpanFull()->schema([
                Select::make('currency')->label('Para birimi')
                    ->options(Currency::options())->required()
                    // Ürün varken para birimi değişirse tüm kuruş tutarları anlamını yitirir.
                    ->disabled(fn (): bool => Product::withTrashed()->exists())
                    ->dehydrated(fn (): bool => ! Product::withTrashed()->exists())
                    ->helperText(fn (): string => Product::withTrashed()->exists()
                        ? 'Katalogda ürün olduğu için para birimi değiştirilemez.'
                        : 'İlk ürün eklendikten sonra kilitlenir.'),
                Toggle::make('prices_include_vat')->label('Fiyatlar KDV dahil girilir')->inline(false),
                TagsInput::make('vat_rates')->label('KDV oranları (%)')
                    ->placeholder('Oran ekle')
                    ->nestedRecursiveRules(['integer', 'min:0', 'max:100'])
                    ->required()->live(),
                Select::make('default_vat_rate')->label('Varsayılan KDV oranı')
                    ->options(fn (Get $get): array => collect((array) $get('vat_rates'))
                        ->mapWithKeys(fn (mixed $r): array => [(int) $r => '%'.(int) $r])->all())
                    ->required()
                    ->in(fn (Get $get): array => array_map(intval(...), (array) $get('vat_rates'))),
            ]),
            Section::make('Vitrin ve satış')->columns(2)->columnSpanFull()->schema([
                Toggle::make('show_lowest_price_30_days')->label('İndirimde "son 30 günün en düşük fiyatı"nı göster')
                    ->helperText('Fiyat etiketi yönetmeliği gereği önerilir.'),
                Toggle::make('show_out_of_stock')->label('Stokta olmayan ürünleri listele'),
                Toggle::make('guest_checkout')->label('Üye olmadan satın almaya izin ver'),
            ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $rates = array_values(array_unique(array_map(intval(...), (array) $data['vat_rates'])));
        sort($rates);
        $data['vat_rates'] = $rates;
        $data['default_vat_rate'] = (int) $data['default_vat_rate'];

        return $data;
    }
}
