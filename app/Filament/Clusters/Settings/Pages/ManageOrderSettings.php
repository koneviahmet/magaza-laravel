<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Domain\Order\Enums\Carrier;
use App\Filament\Support\Admin;
use App\Settings\OrderSettings;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ManageOrderSettings extends StoreSettingsPage
{
    protected static string $settings = OrderSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $navigationLabel = 'Sipariş ve iade';

    protected static ?string $title = 'Sipariş ve iade ayarları';

    protected static ?string $slug = 'siparis';

    protected static ?int $navigationSort = 5;

    public static function canAccess(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageOrders->value);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Müşteri işlemleri')->columns(2)->columnSpanFull()->schema([
                Toggle::make('customer_can_cancel')->label('Müşteri, hazırlanmaya başlanmamış siparişini iptal edebilsin'),
                Toggle::make('returns_enabled')->label('Sipariş sayfasından iade talebi açılabilsin'),
                TextInput::make('return_window_days')->label('Cayma süresi (gün)')->integer()->minValue(14)->maxValue(90)->required()
                    ->helperText('Mesafeli Sözleşmeler Yönetmeliği: en az 14 gün, teslimden itibaren.'),
            ]),
            Section::make('Kargo takip bağlantıları')->columnSpanFull()
                ->description('Takip numarası yerine {tracking} yazın. Yalnızca https:// adresler kabul edilir; boş bırakılan firmada bağlantı gösterilmez.')
                ->schema(collect(Carrier::cases())->reject(fn (Carrier $c): bool => $c === Carrier::Other)
                    ->map(fn (Carrier $c): TextInput => TextInput::make("carrier_tracking_url_templates.{$c->value}")->label($c->getLabel())
                        ->maxLength(255)->url()->startsWith(['https://'])
                        ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                            if (filled($value) && ! str_contains((string) $value, '{tracking}')) {
                                $fail('Bağlantı {tracking} yer tutucusunu içermeli.');
                            }
                        }))->values()->all()),
        ]);
    }
}
