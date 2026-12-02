<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\PaymentManager;
use App\Filament\Forms\MoneyInput;
use App\Filament\Support\Admin;
use App\Settings\PaymentSettings;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ManagePaymentSettings extends StoreSettingsPage
{
    protected static string $settings = PaymentSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?string $navigationLabel = 'Ödeme';

    protected static ?string $title = 'Ödeme ayarları';

    protected static ?string $slug = 'odeme';

    protected static ?int $navigationSort = 4;

    public static function canAccess(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManagePayments->value);
    }

    public function form(Schema $schema): Schema
    {
        $manager = resolve(PaymentManager::class);
        $settings = resolve(PaymentSettings::class);
        $gateways = collect(['iyzico' => 'iyzico', 'paytr' => 'PayTR', 'fake' => 'Test sağlayıcısı (yalnızca yerel/test)'])
            ->filter(fn (string $label, string $code): bool => $manager->has($code))
            ->map(fn (string $label, string $code): string => $label.($manager->isConfigured($code) ? '' : ' — anahtarlar girilmedi'))
            ->all();
        $secret = fn (string $name, string $label, bool $stored): TextInput => TextInput::make($name)->label($label)->password()->revealable(false)
            ->maxLength(255)->autocomplete('off')
            ->placeholder($stored ? '•••••••• (kayıtlı — değiştirmek için yeni değer girin)' : 'Girilmedi');

        return $schema->components([
            Section::make('Yöntemler')->columnSpanFull()->schema([
                CheckboxList::make('enabled_methods')->label('Ödeme adımında gösterilecek yöntemler')
                    ->options(collect(PaymentMethod::cases())->mapWithKeys(fn (PaymentMethod $m): array => [$m->value => $m->getLabel()])->all())
                    ->required()->columns(3),
                Select::make('card_gateway')->label('Kart ödeme sağlayıcısı')->options($gateways)->required()->selectablePlaceholder(false)
                    ->helperText('Kartla ödeme yalnızca seçili sağlayıcının anahtarları girildiyse ödeme adımında görünür.'),
                Select::make('max_installments')->label('En fazla taksit')->options([1 => 'Taksit yok', 2 => '2', 3 => '3', 6 => '6', 9 => '9', 12 => '12'])->required(),
            ]),
            Section::make('iyzico')->columns(2)->columnSpanFull()->collapsible()
                ->description('iyzico mağaza panelinden API ve gizli anahtarı alın. Önce sandbox (test) anahtarlarıyla deneyin.')
                ->schema([
                    Toggle::make('iyzico_sandbox')->label('Sandbox (test) modu')->inline(false)->columnSpanFull(),
                    $secret('iyzico_api_key', 'API anahtarı', filled($settings->iyzico_api_key)),
                    $secret('iyzico_secret_key', 'Gizli anahtar', filled($settings->iyzico_secret_key)),
                    TextInput::make('iyzico_identity_fallback')->label('T.C. kimlik no alınmadığında gönderilecek değer')->required()->regex('/^\d{11}$/')
                        ->helperText('iyzico alıcı kimlik numarası istiyor; müşteriden alınmadığında kullanılacak değeri iyzico ile teyit edin.'),
                ]),
            Section::make('PayTR')->columns(3)->columnSpanFull()->collapsible()
                ->description('PayTR Mağaza Paneli → Destek & Kurulum → Entegrasyon Bilgileri. Bildirim URL\'si olarak aşağıdaki adresi PayTR paneline girin.')
                ->schema([
                    Toggle::make('paytr_test_mode')->label('Test modu')->inline(false)->columnSpanFull(),
                    TextInput::make('paytr_merchant_id')->label('Mağaza no (merchant_id)')->maxLength(20)->regex('/^\d*$/'),
                    $secret('paytr_merchant_key', 'Mağaza parolası (merchant_key)', filled($settings->paytr_merchant_key)),
                    $secret('paytr_merchant_salt', 'Mağaza gizli anahtarı (merchant_salt)', filled($settings->paytr_merchant_salt)),
                    Placeholder::make('paytr_notify')->label('Bildirim URL\'si')->content(route('payments.notify', 'paytr'))->columnSpanFull(),
                ]),
            Section::make('Havale / EFT')->columnSpanFull()->schema([
                TextInput::make('bank_transfer_hold_hours')->label('Ürünler kaç saat ayrılsın')->integer()->minValue(1)->maxValue(168)->required(),
                Placeholder::make('accounts')->hiddenLabel()->content('Banka hesapları: Ayarlar → Banka hesapları.'),
            ]),
            Section::make('Kapıda ödeme')->columns(3)->columnSpanFull()->schema([
                MoneyInput::make('cod_fee')->label('Ek ücret (KDV dahil)')->required(),
                MoneyInput::make('cod_min_order_amount')->label('En az sipariş tutarı'),
                MoneyInput::make('cod_max_order_amount')->label('En çok sipariş tutarı (0 = sınırsız)'),
                TextInput::make('cod_fee_vat_rate')->label('Ek ücret KDV (%)')->integer()->minValue(0)->maxValue(100)->required(),
            ]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        foreach (['cod_fee', 'cod_min_order_amount', 'cod_max_order_amount'] as $key) {
            $data[$key] = MoneyInput::toInput((int) $data[$key]);
        }

        // Kayıtlı gizli anahtarlar forma ASLA geri gönderilmez.
        foreach (PaymentSettings::encrypted() as $key) {
            $data[$key] = null;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        foreach (['cod_fee', 'cod_min_order_amount', 'cod_max_order_amount'] as $key) {
            $data[$key] = (int) MoneyInput::fromInput($data[$key] ?? '0')?->amount;
        }
        $data['enabled_methods'] = array_values((array) $data['enabled_methods']);
        $data['max_installments'] = (int) $data['max_installments'];

        // Boş bırakılan gizli anahtar alanı = mevcut değeri koru.
        $current = resolve(PaymentSettings::class);
        foreach (PaymentSettings::encrypted() as $key) {
            $data[$key] = filled($data[$key] ?? null) ? trim((string) $data[$key]) : $current->{$key};
        }
        $data['paytr_merchant_id'] = filled($data['paytr_merchant_id'] ?? null) ? trim((string) $data['paytr_merchant_id']) : null;

        return $data;
    }
}
