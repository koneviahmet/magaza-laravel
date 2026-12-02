<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Settings\LegalSettings;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ManageLegalSettings extends StoreSettingsPage
{
    protected static string $settings = LegalSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?string $navigationLabel = 'Yasal';

    protected static ?string $title = 'Yasal bilgiler ve saklama';

    protected static ?string $slug = 'yasal';

    protected static ?int $navigationSort = 8;

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Satıcı bilgileri')->columns(2)->columnSpanFull()
                ->description('Sözleşmelerde ve alt bilgide gösterilir (elektronik ticarette tanıtıcı bilgiler).')
                ->schema([
                    TextInput::make('company_title')->label('Ticari unvan')->maxLength(200),
                    TextInput::make('mersis_number')->label('MERSİS no')->maxLength(16)->regex('/^\d{16}$/'),
                    TextInput::make('tax_office')->label('Vergi dairesi')->maxLength(100),
                    TextInput::make('tax_number')->label('Vergi no')->maxLength(11)->regex('/^\d{10,11}$/'),
                    TextInput::make('trade_registry_number')->label('Ticaret sicil no')->maxLength(30),
                    TextInput::make('etbis_number')->label('ETBİS kayıt no')->maxLength(40),
                    TextInput::make('kep_address')->label('KEP adresi')->email()->maxLength(190),
                    TextInput::make('kvkk_contact_email')->label('KVKK başvuru e-postası')->email()->maxLength(190),
                    TextInput::make('address')->label('Adres')->maxLength(300)->columnSpanFull(),
                    Toggle::make('show_seller_info_in_footer')->label('Alt bilgide göster'),
                ]),
            Section::make('Saklama süreleri (gün)')->columns(4)->columnSpanFull()
                ->description('Süre dolunca haftalık imha görevi siler. Siparişler ve sözleşme kopyaları silinmez. Süreleri hukukçunuzla belirleyin.')
                ->schema([
                    TextInput::make('retention_contact_messages_days')->label('İletişim mesajları')->integer()->minValue(30)->maxValue(3650)->required(),
                    TextInput::make('retention_abandoned_carts_days')->label('Terk edilmiş sepetler')->integer()->minValue(7)->maxValue(3650)->required(),
                    TextInput::make('retention_checkout_sessions_days')->label('Tamamlanmamış ödeme oturumları')->integer()->minValue(1)->maxValue(365)->required(),
                    TextInput::make('dsr_response_days')->label('KVKK başvuru yanıt süresi')->integer()->minValue(1)->maxValue(30)->required(),
                ]),
        ]);
    }
}
