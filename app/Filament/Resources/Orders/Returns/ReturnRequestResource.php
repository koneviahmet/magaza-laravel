<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders\Returns;

use App\Domain\Order\Actions\Returns\ReturnActions;
use App\Domain\Order\Data\Actor;
use App\Domain\Order\Enums\ReturnReason;
use App\Domain\Order\Enums\ReturnStatus;
use App\Domain\Order\Exceptions\OrderException;
use App\Domain\Order\Models\ReturnRequest;
use App\Domain\Payment\Actions\RefundPaymentAction;
use App\Domain\Payment\Exceptions\PaymentException;
use App\Domain\Shared\ValueObjects\Money;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Returns\Pages\ListReturnRequests;
use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** İade/değişim talepleri (RMA). Para iadesi sağlayıcı panelinden yapılır; burada kaydedilir. */
class ReturnRequestResource extends Resource
{
    protected static ?string $model = ReturnRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Sales;

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'İade talebi';

    protected static ?string $pluralModelLabel = 'İade talepleri';

    protected static ?string $slug = 'iadeler';

    public static function canViewAny(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ViewOrders->value);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = ReturnRequest::query()->where('status', ReturnStatus::Requested)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        $manage = fn (): bool => (bool) Admin::user()?->can(Permissions::ManageOrders->value);
        $can = fn (ReturnRequest $r, ReturnStatus $to): bool => $manage() && in_array($to, $r->status->next(), true);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['order', 'items.orderItem']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Talep no')->searchable()->weight('bold'),
                TextColumn::make('order.number')->label('Sipariş')->searchable()
                    ->url(fn (ReturnRequest $r): string => OrderResource::getUrl('view', ['record' => $r->order_id])),
                TextColumn::make('status')->label('Durum')->badge(),
                TextColumn::make('reason')->label('Sebep'),
                TextColumn::make('lines')->label('Ürünler')->state(fn (ReturnRequest $r): string => $r->items->map(fn ($i): string => $i->orderItem->name.' ×'.$i->quantity)->implode(', '))->wrap(),
                TextColumn::make('customer_note')->label('Müşteri notu')->limit(60)->placeholder('—')->toggleable(),
                TextColumn::make('refund_amount')->label('İade')->formatStateUsing(fn ($state): string => $state?->format() ?? '—'),
                TextColumn::make('requested_at')->label('Tarih')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Durum')->options(ReturnStatus::class),
                SelectFilter::make('reason')->label('Sebep')->options(ReturnReason::class),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('approve')->label('Onayla')->icon(Heroicon::OutlinedCheck)->color('success')
                        ->visible(fn (ReturnRequest $r): bool => $can($r, ReturnStatus::Approved))
                        ->schema([
                            TextInput::make('return_code')->label('Kargo iade kodu')->maxLength(64)->helperText('Müşteri ürünü bu kodla ücretsiz gönderir.'),
                            Textarea::make('note')->label('Müşteriye not')->maxLength(1000),
                        ])
                        ->action(fn (ReturnRequest $record, array $data) => self::run(fn () => resolve(ReturnActions::class)->approve($record, $data['return_code'] ?? null, $data['note'] ?? null), 'Talep onaylandı')),
                    Action::make('reject')->label('Reddet')->icon(Heroicon::OutlinedXMark)->color('danger')
                        ->visible(fn (ReturnRequest $r): bool => $can($r, ReturnStatus::Rejected))
                        ->schema([Textarea::make('note')->label('Ret sebebi (müşteri görür)')->required()->maxLength(1000)])
                        ->action(fn (ReturnRequest $record, array $data) => self::run(fn () => resolve(ReturnActions::class)->reject($record, $data['note']), 'Talep reddedildi')),
                    Action::make('receive')->label('Ürün teslim alındı')->icon(Heroicon::OutlinedInboxArrowDown)->color('info')
                        ->visible(fn (ReturnRequest $r): bool => $can($r, ReturnStatus::Received))
                        ->fillForm(fn (ReturnRequest $r): array => ['restock' => $r->items->mapWithKeys(fn ($i): array => [$i->id => true])->all()])
                        ->schema(fn (ReturnRequest $r): array => $r->items->map(fn ($i): Toggle => Toggle::make("restock.{$i->id}")
                            ->label($i->orderItem->name." ×{$i->quantity} — satılabilir, stoğa geri al"))->all())
                        ->action(fn (ReturnRequest $record, array $data) => self::run(fn () => resolve(ReturnActions::class)->receive($record, array_map(boolval(...), (array) ($data['restock'] ?? []))), 'Teslim alındı')),
                    Action::make('refund')->label('İadeyi kaydet')->icon(Heroicon::OutlinedBanknotes)->color('success')
                        ->visible(fn (ReturnRequest $r): bool => $can($r, ReturnStatus::Refunded) && Admin::user()?->can(Permissions::ManagePayments->value))
                        ->modalDescription(fn (ReturnRequest $r): string => resolve(RefundPaymentAction::class)->refundable($r->order) instanceof Money
                            ? 'Kartla ödenmiş: "Sağlayıcıdan iade et" açıksa para kart sağlayıcısı üzerinden iade edilir, başarılı olursa talep kapanır.'
                            : 'Para iadesini önce ödeme sağlayıcısının panelinden (veya havale ile) yapın, sonra tutarı burada kaydedin.')
                        ->fillForm(fn (ReturnRequest $r): array => ['amount' => MoneyInput::toInput(money($r->items->sum(fn ($i): int => $i->orderItem ? intdiv($i->orderItem->line_total->amount * $i->quantity, max(1, $i->orderItem->quantity)) : 0)))])
                        ->schema(fn (ReturnRequest $r): array => array_filter([
                            MoneyInput::make('amount')->label('İade edilen tutar')->required()->dehydrateStateUsing(fn ($s) => $s),
                            ($left = resolve(RefundPaymentAction::class)->refundable($r->order)) instanceof Money
                                ? Toggle::make('via_provider')->label('Sağlayıcıdan iade et (kart)')->default(true)->helperText('İade edilebilir: '.$left->format())
                                : null,
                        ]))
                        ->action(fn (ReturnRequest $record, array $data) => self::run(function () use ($record, $data): void {
                            $amount = MoneyInput::fromInput($data['amount']) ?? throw OrderException::returnNotAllowed('tutar geçersiz.');
                            if ((bool) ($data['via_provider'] ?? false)) {
                                // Önce para iadesi; sağlayıcı reddederse talep açık kalır.
                                resolve(RefundPaymentAction::class)->handle($record->order, $amount, "İade talebi {$record->number}", Admin::user());
                            }
                            resolve(ReturnActions::class)->refund($record, $amount, Actor::admin(Admin::user()));
                        }, 'İade kaydedildi')),
                ]),
            ]);
    }

    private static function run(callable $callback, string $success): void
    {
        try {
            $callback();
            Notification::make()->title($success)->success()->send();
        } catch (OrderException|PaymentException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => ListReturnRequests::route('/')];
    }
}
