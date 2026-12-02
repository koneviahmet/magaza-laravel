<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Settings\MailSettings;
use BackedEnum;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ManageMailSettings extends StoreSettingsPage
{
    protected static string $settings = MailSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?string $navigationLabel = 'E-posta';

    protected static ?string $title = 'E-posta ayarları';

    protected static ?string $slug = 'e-posta';

    protected static ?int $navigationSort = 4;

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()
                ->description('SMTP sunucu bilgileri güvenlik için .env dosyasında tutulur.')
                ->schema([
                    TextInput::make('from_name')->label('Gönderen adı')->required()->maxLength(100),
                    TextInput::make('from_address')->label('Gönderen adresi')->email()->maxLength(190),
                    TagsInput::make('admin_notification_emails')->label('Yönetici bildirim adresleri')
                        ->placeholder('adres ekle')
                        ->nestedRecursiveRules(['email'])
                        ->helperText('Yeni sipariş, düşük stok gibi bildirimler bu adreslere gider.')
                        ->columnSpanFull(),
                ]),
        ]);
    }
}
