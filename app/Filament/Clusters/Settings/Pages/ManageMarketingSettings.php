<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Settings\MarketingSettings;
use BackedEnum;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

class ManageMarketingSettings extends StoreSettingsPage
{
    protected static string $settings = MarketingSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static ?string $navigationLabel = 'Pazarlama';

    protected static ?string $title = 'Pazarlama ayarları';

    protected static ?string $slug = 'pazarlama';

    protected static ?int $navigationSort = 6;

    public function form(Schema $schema): Schema
    {
        $feedUrl = fn (): string => route('store.feed.google', resolve(MarketingSettings::class)->feed_token);

        return $schema->components([
            Section::make('Ölçüm ve reklam etiketleri')->columns(3)->columnSpanFull()
                ->description('Etiketler yalnızca ziyaretçi çerez onayı verdiyse yüklenir (Google Consent Mode v2). Çerez bandı Faz 13 ile gelir.')
                ->schema([
                    TextInput::make('ga4_measurement_id')->label('Google Analytics 4')->placeholder('G-XXXXXXX')->regex('/^G-[A-Z0-9]{4,12}$/')->maxLength(16),
                    TextInput::make('gtm_container_id')->label('Google Tag Manager')->placeholder('GTM-XXXXXX')->regex('/^GTM-[A-Z0-9]{4,10}$/')->maxLength(16)
                        ->helperText('GTM girilirse GA4 GTM üzerinden yönetilir.'),
                    TextInput::make('meta_pixel_id')->label('Meta Pixel')->regex('/^\d{6,20}$/')->maxLength(20),
                ]),
            Section::make('Ürün beslemesi (Google Merchant / Meta katalog)')->columnSpanFull()->schema([
                Toggle::make('feed_enabled')->label('Beslemeyi yayınla'),
                Placeholder::make('feed_url')->label('Besleme adresi (gizli tutun)')
                    ->content(fn (): HtmlString => new HtmlString('<code class="text-xs break-all">'.e($feedUrl()).'</code>')),
            ]),
            Section::make('Formlar')->columns(2)->columnSpanFull()->schema([
                Toggle::make('newsletter_enabled')->label('Bülten aboneliği (alt bilgide)'),
                Toggle::make('contact_form_enabled')->label('İletişim formu'),
            ]),
        ]);
    }
}
