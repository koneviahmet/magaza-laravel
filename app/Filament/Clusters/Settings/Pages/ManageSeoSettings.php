<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Settings\SeoSettings;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ManageSeoSettings extends StoreSettingsPage
{
    protected static string $settings = SeoSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static ?string $navigationLabel = 'SEO';

    protected static ?string $title = 'SEO ayarları';

    protected static ?string $slug = 'seo';

    protected static ?int $navigationSort = 3;

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                TextInput::make('title_template')->label('Sayfa başlığı şablonu')->required()->maxLength(120)
                    ->helperText('%s sayfa başlığıyla değiştirilir. Örn: "%s | Tesbih Mağazası"')
                    ->rule('regex:/%s/'),
                TextInput::make('google_site_verification')->label('Google Search Console doğrulama kodu')->maxLength(100),
                Textarea::make('default_meta_description')->label('Varsayılan açıklama')->rows(3)->maxLength(300)
                    ->columnSpanFull(),
                FileUpload::make('default_og_image')->label('Paylaşım görseli (1200×630)')
                    ->disk('public')->directory('seo')->image()
                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(2048),
                Toggle::make('allow_indexing')->label('Arama motorları siteyi dizine eklesin')
                    ->helperText('Site yayına alınana kadar kapalı tutun.'),
            ]),
        ]);
    }
}
