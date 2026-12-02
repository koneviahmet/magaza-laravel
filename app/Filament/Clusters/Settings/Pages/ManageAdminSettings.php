<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Http\Middleware\SetPanelLocale;
use App\Settings\AdminSettings;
use BackedEnum;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ManageAdminSettings extends StoreSettingsPage
{
    protected static string $settings = AdminSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?string $navigationLabel = 'Panel görünümü';

    protected static ?string $title = 'Panel görünümü';

    protected static ?string $slug = 'panel';

    protected static ?int $navigationSort = 9;

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                ColorPicker::make('primary_color')->label('Panel ana rengi')->required()
                    ->regex('/^#[0-9a-fA-F]{6}$/')
                    ->helperText('Kaydettikten sonra sayfayı yenileyin.'),
                Select::make('default_locale')->label('Yeni yöneticiler için panel dili')
                    ->options(array_combine(SetPanelLocale::SUPPORTED, ['Türkçe', 'English']))
                    ->required(),
            ]),
        ]);
    }
}
