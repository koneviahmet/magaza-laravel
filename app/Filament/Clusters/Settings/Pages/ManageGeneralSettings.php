<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Settings\GeneralSettings;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ManageGeneralSettings extends StoreSettingsPage
{
    protected static string $settings = GeneralSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $navigationLabel = 'Genel';

    protected static ?string $title = 'Genel ayarlar';

    protected static ?string $slug = 'genel';

    protected static ?int $navigationSort = 1;

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Mağaza')->columns(2)->columnSpanFull()->schema([
                TextInput::make('store_name')->label('Mağaza adı')->required()->maxLength(100),
                TextInput::make('tagline')->label('Slogan')->maxLength(160),
                FileUpload::make('logo_path')->label('Logo')
                    ->disk('public')->directory('brand')->image()
                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp']) // SVG kapalı (XSS)
                    ->maxSize(2048),
                FileUpload::make('favicon_path')->label('Favicon')
                    ->disk('public')->directory('brand')->image()
                    ->acceptedFileTypes(['image/png', 'image/x-icon', 'image/vnd.microsoft.icon'])
                    ->maxSize(512),
            ]),
            Section::make('İletişim')->columns(2)->columnSpanFull()->schema([
                TextInput::make('email')->label('E-posta')->email()->maxLength(190),
                TextInput::make('phone')->label('Telefon')->tel()->maxLength(30),
                TextInput::make('whatsapp')->label('WhatsApp')->tel()->maxLength(30)
                    ->helperText('Uluslararası biçimde: +905xxxxxxxxx'),
                Textarea::make('address')->label('Adres')->rows(3)->maxLength(500),
                KeyValue::make('social_links')->label('Sosyal medya')
                    ->keyLabel('Platform')->valueLabel('Adres (https://...)')
                    ->rules(['array'])
                    ->columnSpanFull(),
            ]),
            Section::make('Bakım modu')->columnSpanFull()->schema([
                Toggle::make('maintenance_mode')->label('Mağazayı bakım moduna al')
                    ->helperText('Açıkken ziyaretçiler mağazayı göremez; yöneticiler görmeye devam eder.'),
            ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Yalnızca https bağlantılar.
        $data['social_links'] = array_filter(
            (array) ($data['social_links'] ?? []),
            fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false,
        );

        return $data;
    }
}
