<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders;

use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Models\Order;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Siparişler — bu fazda salt okunur. Durum değiştirme, kargo, iade Faz 8'de. */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Sales;

    protected static ?string $modelLabel = 'Sipariş';

    protected static ?string $pluralModelLabel = 'Siparişler';

    protected static ?string $slug = 'siparisler';

    protected static ?string $recordTitleAttribute = 'number';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ViewOrders->value);
    }

    public static function canView(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Order::query()->where('status', OrderStatus::PendingPayment)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('No')->searchable()->copyable(),
                TextColumn::make('placed_at')->label('Tarih')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('customer_name')->label('Müşteri')->searchable()->description(fn (Order $r): string => $r->email),
                TextColumn::make('grand_total')->label('Tutar')->formatStateUsing(fn ($state) => $state->format()),
                TextColumn::make('status')->label('Durum')->badge(),
                TextColumn::make('payment_status')->label('Ödeme')->badge(),
            ])
            ->filters([SelectFilter::make('status')->label('Durum')->options(OrderStatus::class)])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $money = fn ($state): string => $state?->format() ?? '—';

        return $schema->components([
            Section::make('Sipariş')->columns(4)->columnSpanFull()->schema([
                TextEntry::make('number')->label('No'),
                TextEntry::make('placed_at')->label('Tarih')->dateTime('d.m.Y H:i'),
                TextEntry::make('status')->label('Durum')->badge(),
                TextEntry::make('payment_status')->label('Ödeme')->badge(),
                TextEntry::make('customer_name')->label('Müşteri'),
                TextEntry::make('email')->label('E-posta'),
                TextEntry::make('phone')->label('Telefon'),
                TextEntry::make('reserved_until')->label('Stok ayrıldı (son)')->dateTime('d.m.Y H:i')->placeholder('—'),
            ]),
            Section::make('Ürünler')->columnSpanFull()->schema([
                RepeatableEntry::make('items')->hiddenLabel()->columns(5)->schema([
                    TextEntry::make('name')->label('Ürün')->columnSpan(2)->formatStateUsing(fn (string $state, $record): string => $record->variant_label ? "{$state} · {$record->variant_label}" : $state),
                    TextEntry::make('sku')->label('SKU'),
                    TextEntry::make('quantity')->label('Adet'),
                    TextEntry::make('line_total')->label('Tutar')->formatStateUsing($money),
                ]),
            ]),
            Section::make('Tutarlar')->columns(4)->columnSpanFull()->schema([
                TextEntry::make('subtotal')->label('Ara toplam')->formatStateUsing($money),
                TextEntry::make('discount_total')->label('İndirim')->formatStateUsing($money)
                    ->helperText(fn (Order $record): ?string => $record->adjustments()->get()->map(fn ($a): string => $a->label.($a->coupon_code ? " ({$a->coupon_code})" : ''))->implode(', ') ?: null),
                TextEntry::make('shipping_total')->label('Kargo')->formatStateUsing($money),
                TextEntry::make('vat_total')->label('KDV')->formatStateUsing($money),
                TextEntry::make('grand_total')->label('Genel toplam')->formatStateUsing($money)->weight('bold'),
            ]),
            Section::make('Kargo gönderileri')->columnSpanFull()->collapsible()
                ->visible(fn (Order $record): bool => $record->shipments()->exists())
                ->schema([
                    RepeatableEntry::make('shipments')->hiddenLabel()->columns(4)->schema([
                        TextEntry::make('shipped_at')->label('Tarih')->dateTime('d.m.Y H:i'),
                        TextEntry::make('carrier')->label('Firma')->formatStateUsing(fn ($state, $record): string => $record->carrierLabel()),
                        TextEntry::make('tracking_number')->label('Takip no')->copyable()->url(fn ($record): ?string => $record->tracking_url, true),
                        TextEntry::make('items_summary')->label('İçerik')->state(fn ($record): string => $record->items()->with('orderItem')->get()->map(fn ($i): string => $i->orderItem?->name.' ×'.$i->quantity)->implode(', ')),
                    ]),
                ]),
            Section::make('Notlar')->columnSpanFull()->collapsible()
                ->visible(fn (Order $record): bool => $record->notes()->exists())
                ->schema([
                    RepeatableEntry::make('notes')->hiddenLabel()->columns(4)->schema([
                        TextEntry::make('created_at')->label('Tarih')->dateTime('d.m.Y H:i'),
                        TextEntry::make('user.name')->label('Yazan')->placeholder('—'),
                        TextEntry::make('is_customer_visible')->label('Görünürlük')->formatStateUsing(fn (bool $state): string => $state ? 'Müşteri görüyor' : 'İç not')->badge(),
                        TextEntry::make('body')->label('Not')->columnSpanFull(),
                    ]),
                ]),
            Section::make('Durum geçmişi')->columnSpanFull()->collapsible()->collapsed()->schema([
                RepeatableEntry::make('statusHistory')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('created_at')->label('Tarih')->dateTime('d.m.Y H:i'),
                    TextEntry::make('to_status')->label('Durum')->formatStateUsing(fn (string $state): string => OrderStatus::tryFrom($state)?->getLabel() ?? $state),
                    TextEntry::make('actor_type')->label('Yapan')->formatStateUsing(fn (string $state): string => ['customer' => 'Müşteri', 'admin' => 'Yönetici', 'system' => 'Sistem', 'gateway' => 'Ödeme sağlayıcı'][$state] ?? $state),
                    TextEntry::make('reason')->label('Not')->placeholder('—'),
                ]),
            ]),
            Section::make('Ödeme denemeleri')->columnSpanFull()->collapsible()->schema([
                RepeatableEntry::make('payments')->hiddenLabel()->columns(5)->schema([
                    TextEntry::make('created_at')->label('Tarih')->dateTime('d.m.Y H:i'),
                    TextEntry::make('method')->label('Yöntem')->badge(),
                    TextEntry::make('status')->label('Durum')->badge(),
                    TextEntry::make('amount')->label('Tutar')->formatStateUsing($money),
                    TextEntry::make('failure_message')->label('Not')->placeholder('—')
                        ->formatStateUsing(fn ($state, $record): string => trim(($record->card_last_four ? '**** '.$record->card_last_four.' ' : '').($state ?? '').($record->is_test ? ' (test)' : ''))),
                ]),
            ]),
            Section::make('Teslimat')->columns(2)->columnSpanFull()->schema([
                TextEntry::make('shippingAddress.address')->label('Teslimat adresi')->state(fn (Order $r): string => ($r->shippingAddress?->fullName() ?? '').' — '.($r->shippingAddress?->oneLine() ?? '')),
                TextEntry::make('billing')->label('Fatura')->state(fn (Order $r): string => $r->billingAddress?->billing_type === 'corporate'
                    ? "{$r->billingAddress->company_name} — {$r->billingAddress->tax_office} / {$r->billingAddress->tax_number}"
                    : ($r->billingAddress?->fullName() ?? '').' — '.($r->billingAddress?->oneLine() ?? '')),
                TextEntry::make('shipping_method_snapshot.name')->label('Kargo yöntemi'),
                TextEntry::make('customer_note')->label('Sipariş notu')->placeholder('—'),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListOrders::route('/'), 'view' => ViewOrder::route('/{record}')];
    }
}
