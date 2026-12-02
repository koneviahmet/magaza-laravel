<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Domain\Notification\Sms\SmsChannel;
use App\Domain\Notification\Sms\SmsException;
use App\Domain\Notification\Support\NotificationTemplates;
use App\Domain\Order\Models\Order;
use App\Filament\Support\Admin;
use App\Http\Controllers\Admin\MailPreviewController;
use App\Settings\NotificationSettings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ManageNotificationSettings extends StoreSettingsPage
{
    protected static string $settings = NotificationSettings::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static ?string $navigationLabel = 'Bildirimler';

    protected static ?string $title = 'Bildirim ayarları';

    protected static ?string $slug = 'bildirimler';

    protected static ?int $navigationSort = 7;

    /** Kapatılabilir müşteri bildirimleri. Sipariş teyidi ve iptali kapatılamaz (yasal/işlemsel). */
    public const array OPTIONAL = [
        'order.payment_received' => 'Ödeme alındı',
        'order.shipped' => 'Kargoya verildi',
        'order.delivered' => 'Teslim edildi',
        'order.return' => 'İade talebi güncellemeleri',
        'stock.available' => 'Stok geldi (müşteri talebiyle)',
    ];

    public function form(Schema $schema): Schema
    {
        $preview = fn (string $code): string => route('admin.mail.preview', $code);

        return $schema->components([
            Section::make('Müşteri e-postaları')->columnSpanFull()
                ->description('Sipariş teyidi, iptal ve hesap güvenliği e-postaları her zaman gönderilir.')
                ->schema([
                    CheckboxList::make('enabled_codes')->label('Gönderilecek bildirimler')->options(self::OPTIONAL)->columns(2)
                        ->afterStateHydrated(fn (CheckboxList $c): CheckboxList => $c->state(array_values(array_diff(array_keys(self::OPTIONAL), resolve(NotificationSettings::class)->disabled_codes))))
                        ->dehydrated(false),
                    Textarea::make('mail_footer')->label('E-posta alt bilgisi')->rows(2)->maxLength(300)
                        ->helperText('Örn. MERSİS no, KEP adresi. Mağaza adresi ve iletişim bilgisi otomatik eklenir.'),
                    Placeholder::make('preview')->label('Önizleme (son siparişle, kayıtlı metinlerle)')
                        ->content(new HtmlString(collect(array_intersect_key(array_map(fn (array $d): string => $d['label'], NotificationTemplates::CATALOG), array_flip(MailPreviewController::CODES)))
                            ->map(fn (string $l, string $c): string => '<a class="underline" target="_blank" href="'.e($preview($c)).'">'.e($l).'</a>')->implode(' · '))),
                ]),
            Section::make('E-posta metinleri')->columnSpanFull()->collapsible()
                ->description('Konu, giriş ve kapanış paragrafını değiştirebilirsiniz. Boş alan = varsayılan metin. Sipariş tablosu, banka bilgileri ve düğmeler otomatik eklenir. Yalnızca düz metin.')
                ->schema([Tabs::make('templates')->tabs(array_map($this->templateTab(...), array_keys(NotificationTemplates::CATALOG)))]),
            Section::make('Yönetici bildirimleri')->columnSpanFull()
                ->description('Panel zilinde yetkili kullanıcılara her zaman düşer. E-posta adresleri: Ayarlar → E-posta.')
                ->schema([Toggle::make('admin_new_order_mail')->label('Yeni siparişte e-posta gönder')]),
            Section::make('SMS')->columns(2)->columnSpanFull()->schema([
                Select::make('sms_driver')->label('SMS sağlayıcı')->required()->live()
                    ->options(['null' => 'Kapalı', 'log' => 'Deneme (gönderme, kayda yaz)', 'netgsm' => 'Netgsm']),
                TextInput::make('sms_header')->label('Gönderici adı (mesaj başlığı)')->maxLength(11)->minLength(3)
                    ->helperText('Sağlayıcıda tanımlı ve onaylı başlık.'),
                CheckboxList::make('sms_codes')->label('SMS ile de gönderilecekler')->options(['order.shipped' => 'Kargoya verildi'])->columnSpanFull(),
                TextInput::make('netgsm_username')->label('Netgsm abone no')->maxLength(20)->autocomplete('off')
                    ->visible(fn (Get $get): bool => $get('sms_driver') === 'netgsm'),
                TextInput::make('netgsm_password')->label('API alt kullanıcı şifresi')->password()->revealable(false)->maxLength(100)->autocomplete('off')
                    ->visible(fn (Get $get): bool => $get('sms_driver') === 'netgsm')
                    ->placeholder(fn (): string => filled(resolve(NotificationSettings::class)->netgsm_password) ? '•••••••• (kayıtlı — değiştirmek için yazın)' : 'Girilmedi')
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? $state : resolve(NotificationSettings::class)->netgsm_password)
                    ->afterStateHydrated(fn (TextInput $c): TextInput => $c->state(null)),
            ]),
            Section::make('Terk edilmiş sepet')->columns(2)->columnSpanFull()
                ->description('Ticari ileti sayılır: yalnızca ticari ileti izni veren üyelere ve bültene onaylı abone misafirlere, sepet başına bir kez gönderilir.')
                ->schema([
                    Toggle::make('abandoned_cart_enabled')->label('Hatırlatma gönder'),
                    TextInput::make('abandoned_cart_delay_hours')->label('Sepet hareketsiz kaldıktan kaç saat sonra')->integer()->minValue(1)->maxValue(47)->required(),
                ]),
        ]);
    }

    private function templateKey(string $code): string
    {
        return str_replace('.', '__', $code);
    }

    private function templateTab(string $code): Tab
    {
        $def = NotificationTemplates::CATALOG[$code];
        $key = $this->templateKey($code);
        $hydrate = fn (string $field): \Closure => fn (TextInput|Textarea $component): TextInput|Textarea => $component->state(resolve(NotificationSettings::class)->templates[$code][$field] ?? null);
        $help = 'Kullanılabilir: '.implode(', ', array_map(fn (string $p): string => '{'.$p.'} '.NotificationTemplates::PLACEHOLDERS[$p], $def['placeholders']));

        return Tab::make($def['label'])->schema([
            TextInput::make("tpl.{$key}.subject")->label('Konu')->maxLength(NotificationTemplates::SUBJECT_MAX)
                ->afterStateHydrated($hydrate('subject'))->dehydrated(false)->helperText($help),
            Textarea::make("tpl.{$key}.intro")->label('Giriş paragrafı (en üstte)')->rows(3)->maxLength(NotificationTemplates::TEXT_MAX)
                ->afterStateHydrated($hydrate('intro'))->dehydrated(false),
            Textarea::make("tpl.{$key}.outro")->label('Kapanış paragrafı (imzadan önce)')->rows(3)->maxLength(NotificationTemplates::TEXT_MAX)
                ->afterStateHydrated($hydrate('outro'))->dehydrated(false),
        ]);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $templates = [];
        foreach ((array) ($this->data['tpl'] ?? []) as $key => $row) {
            $templates[str_replace('__', '.', (string) $key)] = (array) $row;
        }
        try {
            $data['templates'] = NotificationTemplates::sanitize($templates);
        } catch (InvalidArgumentException $e) {
            [$path, $message] = explode('|', $e->getMessage(), 2);
            [$code, $field] = [substr($path, 0, (int) strrpos($path, '.')), substr($path, (int) strrpos($path, '.') + 1)];
            throw ValidationException::withMessages(['data.tpl.'.$this->templateKey($code).'.'.$field => $message]);
        }

        $enabled = (array) ($this->data['enabled_codes'] ?? []);
        $data['disabled_codes'] = array_values(array_diff(array_keys(self::OPTIONAL), $enabled));
        unset($data['enabled_codes']);

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testMail')->label('Deneme e-postası')->icon(Heroicon::OutlinedEnvelope)->color('gray')
                ->schema([Select::make('code')->label('Bildirim')->required()->options(array_map(fn (array $d): string => $d['label'], array_intersect_key(NotificationTemplates::CATALOG, array_flip(MailPreviewController::CODES))))])
                ->modalDescription('Son sipariş verisiyle, kaydedilmiş metinler kullanılarak yalnızca size gönderilir.')
                ->action(function (array $data): void {
                    $order = Order::query()->latest('id')->first();
                    $email = (string) Admin::user()?->email;
                    if (! $order instanceof Order || $email === '') {
                        Notification::make()->title('Deneme için en az bir sipariş gerekir.')->warning()->send();

                        return;
                    }
                    NotificationFacade::sendNow(NotificationFacade::route('mail', $email), MailPreviewController::make((string) $data['code'], $order), ['mail']);
                    Notification::make()->title('Gönderildi')->body($email)->success()->send();
                }),
            Action::make('testSms')->label('Deneme SMS')->icon(Heroicon::OutlinedDevicePhoneMobile)
                ->schema([TextInput::make('phone')->label('Cep telefonu')->tel()->required()->regex('/^(\+?90)?5\d{9}$/')])
                ->action(function (array $data): void {
                    try {
                        $id = SmsChannel::provider()->send((string) $data['phone'], store()->name().': deneme mesajidir.');
                        Notification::make()->title('Gönderildi')->body("İş no: {$id}")->success()->send();
                    } catch (SmsException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
