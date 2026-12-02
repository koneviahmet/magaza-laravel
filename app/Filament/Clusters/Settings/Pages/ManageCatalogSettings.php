<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Settings\CatalogSettings;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ManageCatalogSettings extends StoreSettingsPage
{
    protected static string $settings = CatalogSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?string $navigationLabel = 'Katalog';

    protected static ?string $title = 'Katalog ayarları';

    protected static ?string $slug = 'katalog';

    protected static ?int $navigationSort = 3;

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Stok ve liste')->columns(2)->columnSpanFull()->schema([
                TextInput::make('low_stock_threshold')->label('Düşük stok eşiği (varsayılan)')->integer()->minValue(0)->maxValue(1000)->required(),
                TextInput::make('products_per_page')->label('Sayfa başına ürün')->integer()->minValue(6)->maxValue(96)->required(),
                TextInput::make('new_badge_days')->label('"Yeni" rozeti kaç gün görünsün')->integer()->minValue(0)->maxValue(365)->required(),
                TextInput::make('max_variant_combinations')->label('En fazla varyant kombinasyonu')->integer()->minValue(1)->maxValue(500)->required(),
            ]),
            Section::make('Yorumlar')->columns(2)->columnSpanFull()->schema([
                Toggle::make('reviews_enabled')->label('Ürün yorumları açık'),
                Toggle::make('reviews_require_approval')->label('Yorumlar onaydan sonra yayınlansın'),
            ]),
        ]);
    }
}
