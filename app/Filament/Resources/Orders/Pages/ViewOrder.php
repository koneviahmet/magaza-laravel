<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders\Pages;

use App\Domain\Order\Actions\AddOrderNoteAction;
use App\Domain\Order\Actions\CancelOrderAction;
use App\Domain\Order\Actions\CreateShipmentAction;
use App\Domain\Order\Actions\MarkOrderDeliveredAction;
use App\Domain\Order\Actions\TransitionOrderStatusAction;
use App\Domain\Order\Data\Actor;
use App\Domain\Order\Enums\CancelReason;
use App\Domain\Order\Enums\Carrier;
use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Exceptions\OrderException;
use App\Domain\Order\Models\Order;
use App\Domain\Payment\Actions\ConfirmBankTransferAction;
use App\Domain\Payment\Actions\MarkPaymentSucceededAction;
use App\Domain\Payment\Actions\RefundPaymentAction;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Exceptions\PaymentException;
use App\Domain\Payment\Models\Payment;
use App\Domain\Shared\ValueObjects\Money;
use App\Filament\Forms\MoneyInput;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\Admin;
use App\Support\Auth\Permissions;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sipariş ayrıntısı ve işlemleri. Düğmeler yalnızca durum makinesinin izin verdiği geçişlerde görünür;
 * tüm işlemler Domain Action'larından geçer.
 */
class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        $manage = fn (): bool => (bool) Admin::user()?->can(Permissions::ManageOrders->value);
        $payments = fn (): bool => (bool) Admin::user()?->can(Permissions::ManagePayments->value);
        $can = fn (Order $o, OrderStatus $to): bool => $manage() && $o->status->canTransitionTo($to, 'admin');

        return [
            Action::make('prepare')->label('Hazırlamaya başla')->icon(Heroicon::OutlinedArchiveBox)->color('info')
                ->visible(fn (Order $record): bool => $can($record, OrderStatus::Preparing))
                ->action(fn (Order $record) => $this->run(fn () => resolve(TransitionOrderStatusAction::class)->handle($record, OrderStatus::Preparing, Actor::admin(Admin::user())), 'Sipariş hazırlanıyor')),

            Action::make('ship')->label('Kargoya ver')->icon(Heroicon::OutlinedTruck)->color('primary')
                ->visible(fn (Order $record): bool => $manage() && in_array($record->status, [OrderStatus::Preparing, OrderStatus::Shipped], true)
                    && array_sum(resolve(CreateShipmentAction::class)->remaining($record)) > 0)
                ->fillForm(fn (Order $record): array => ['qty' => resolve(CreateShipmentAction::class)->remaining($record)])
                ->schema(fn (Order $record): array => [
                    Grid::make(2)->schema([
                        Select::make('carrier')->label('Kargo firması')->options(Carrier::class)->required()->live()
                            ->default(($record->shipping_method_snapshot['carrier'] ?? null) ?: null),
                        TextInput::make('carrier_name')->label('Firma adı')->maxLength(100)
                            ->visible(fn (Get $get): bool => $get('carrier') === Carrier::Other->value || $get('carrier') === Carrier::Other),
                        TextInput::make('tracking')->label('Takip numarası')->maxLength(64)->required(),
                    ]),
                    Grid::make(3)->schema(
                        $record->items()->get()->map(fn ($item): TextInput => TextInput::make("qty.{$item->id}")
                            ->label($item->name.($item->variant_label ? " · {$item->variant_label}" : ''))
                            ->integer()->minValue(0)->maxValue(resolve(CreateShipmentAction::class)->remaining($record)[$item->id] ?? 0)
                            ->suffix('/ '.(resolve(CreateShipmentAction::class)->remaining($record)[$item->id] ?? 0)))->all()
                    ),
                ])
                ->modalDescription('Kısmi gönderi için adetleri azaltabilirsiniz.')
                ->action(fn (Order $record, array $data) => $this->run(fn () => resolve(CreateShipmentAction::class)->handle(
                    $record, Carrier::from((string) ($data['carrier'] instanceof Carrier ? $data['carrier']->value : $data['carrier'])),
                    $data['tracking'] ?? null, Actor::admin(Admin::user()),
                    array_map(intval(...), (array) ($data['qty'] ?? [])), $data['carrier_name'] ?? null,
                ), 'Kargo kaydı oluşturuldu')),

            Action::make('deliver')->label('Teslim edildi')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->visible(fn (Order $record): bool => $can($record, OrderStatus::Delivered))
                ->requiresConfirmation()->modalDescription('Kapıda ödemeli siparişte tahsilat da kaydedilir. Cayma süresi bugünden başlar.')
                ->action(fn (Order $record) => $this->run(fn () => resolve(MarkOrderDeliveredAction::class)->handle($record, Actor::admin(Admin::user())), 'Teslim edildi olarak işaretlendi')),

            Action::make('confirmTransfer')->label('Havaleyi onayla')->icon(Heroicon::OutlinedBanknotes)->color('success')
                ->visible(fn (Order $record): bool => $payments() && $record->payment_status === PaymentStatus::AwaitingTransfer && $record->status !== OrderStatus::Cancelled)
                ->modalDescription('Banka hesabınıza gelen tutarı girin. Sipariş toplamıyla eşleşmezse onaylanmaz.')
                ->fillForm(fn (Order $record): array => ['amount' => MoneyInput::toInput($record->grand_total)])
                ->schema([MoneyInput::make('amount')->label('Gelen tutar')->required()->dehydrateStateUsing(fn ($s) => $s)])
                ->action(fn (Order $record, array $data) => $this->run(fn () => resolve(ConfirmBankTransferAction::class)->handle($record, (int) MoneyInput::fromInput($data['amount'])?->amount, Admin::user()), 'Havale onaylandı, sipariş onaylı duruma geçti')),

            ActionGroup::make([
                Action::make('hold')->label('İncelemeye al')->icon(Heroicon::OutlinedPauseCircle)
                    ->visible(fn (Order $record): bool => $can($record, OrderStatus::OnHold))
                    ->schema([Textarea::make('reason')->label('Sebep')->required()->maxLength(500)])
                    ->action(fn (Order $record, array $data) => $this->run(fn () => resolve(TransitionOrderStatusAction::class)->handle($record, OrderStatus::OnHold, Actor::admin(Admin::user()), $data['reason']), 'İncelemeye alındı')),
                Action::make('confirm')->label('Onayla')->icon(Heroicon::OutlinedCheck)
                    ->visible(fn (Order $record): bool => $can($record, OrderStatus::Confirmed) && in_array($record->payment_status, [PaymentStatus::Paid, PaymentStatus::CodPending], true))
                    ->action(fn (Order $record) => $this->run(fn () => resolve(TransitionOrderStatusAction::class)->handle($record, OrderStatus::Confirmed, Actor::admin(Admin::user())), 'Onaylandı')),
                Action::make('codCollected')->label('Kapıda tahsil edildi')->icon(Heroicon::OutlinedCheckBadge)
                    ->visible(fn (Order $record): bool => $payments() && $record->payment_status === PaymentStatus::CodPending)
                    ->requiresConfirmation()->modalDescription('Kargo firması tahsilatı bildirdiğinde işaretleyin.')
                    ->action(fn (Order $record) => $this->run(function () use ($record): void {
                        DB::transaction(function () use ($record): void {
                            $payment = Payment::query()->where('order_id', $record->id)->where('method', PaymentMethod::CashOnDelivery->value)->lockForUpdate()->latest('id')->firstOrFail();
                            $order = Order::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
                            resolve(MarkPaymentSucceededAction::class)->handle($payment, $order, null, 'admin', Admin::id(), $order->grand_total->amount);
                        });
                    }, 'Tahsilat kaydedildi')),
                Action::make('note')->label('Not ekle')->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
                    ->visible($manage)
                    ->schema([
                        Textarea::make('body')->label('Not')->required()->maxLength(2000)->rows(4),
                        Toggle::make('visible')->label('Müşteri görsün (sipariş sayfasında)'),
                    ])
                    ->action(fn (Order $record, array $data) => $this->run(fn () => resolve(AddOrderNoteAction::class)->handle($record, Admin::user(), $data['body'], (bool) ($data['visible'] ?? false)), 'Not eklendi')),
                Action::make('printSummary')->label('Sipariş özeti yazdır')->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (Order $record): string => route('admin.orders.print', [$record, 'summary']), shouldOpenInNewTab: true),
                Action::make('printSlip')->label('Paketleme fişi yazdır')->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (Order $record): string => route('admin.orders.print', [$record, 'packing-slip']), shouldOpenInNewTab: true),
                Action::make('providerRefund')->label('Kart iadesi (sağlayıcıdan)')->icon(Heroicon::OutlinedArrowUturnLeft)->color('warning')
                    ->visible(fn (Order $record): bool => $payments() && resolve(RefundPaymentAction::class)->refundable($record) instanceof Money)
                    ->modalDescription(fn (Order $record): string => 'Para, ödemenin alındığı sağlayıcı üzerinden karta iade edilir. İade edilebilir: '
                        .resolve(RefundPaymentAction::class)->refundable($record)?->format().'. Sipariş durumu değişmez; iptal/iade talebini ayrıca işleyin.')
                    ->fillForm(fn (Order $record): array => ['amount' => MoneyInput::toInput(resolve(RefundPaymentAction::class)->refundable($record))])
                    ->schema([
                        MoneyInput::make('amount')->label('İade tutarı')->required(),
                        TextInput::make('reason')->label('Sebep (kayıt için)')->required()->maxLength(200),
                    ])
                    ->requiresConfirmation()
                    ->action(fn (Order $record, array $data) => $this->run(function () use ($record, $data): void {
                        $amount = MoneyInput::fromInput($data['amount']) ?? throw new PaymentException('Tutar geçersiz.');
                        resolve(RefundPaymentAction::class)->handle($record, $amount, (string) $data['reason'], Admin::user());
                    }, 'Para iadesi sağlayıcıya iletildi ve onaylandı')),
                Action::make('cancel')->label('Siparişi iptal et')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->visible(fn (Order $record): bool => $can($record, OrderStatus::Cancelled))
                    ->modalDescription(fn (Order $record): string => 'Kargoya verilmemiş ürünler stoğa geri döner.'.($record->payment_status === PaymentStatus::Paid ? ' Ödeme alınmış: para iadesini "Kart iadesi (sağlayıcıdan)" ile ya da sağlayıcı panelinden yapın.' : ''))
                    ->schema([
                        Select::make('reason')->label('Sebep')->options(CancelReason::class)->required(),
                        Textarea::make('note')->label('Açıklama')->maxLength(500),
                    ])
                    ->action(fn (Order $record, array $data) => $this->run(fn () => resolve(CancelOrderAction::class)->handle(
                        $record, Actor::admin(Admin::user()),
                        $data['reason'] instanceof CancelReason ? $data['reason'] : CancelReason::from((string) $data['reason']),
                        $data['note'] ?? null,
                    ), 'Sipariş iptal edildi')),
            ])->label('Diğer')->icon(Heroicon::OutlinedEllipsisVertical)->button(),
        ];
    }

    /**
     * Bilgi ekranı kaydı doğrudan okur; form durumuna veri koymayız. Böylece ne Money nesneleri
     * Livewire'a girer ne de access_token_hash gibi alanlar tarayıcıya gönderilir.
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [];
    }

    private function run(callable $callback, string $success): void
    {
        try {
            $callback();
            Notification::make()->title($success)->success()->send();
        } catch (OrderException|PaymentException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('İşlem tamamlanamadı')->danger()->send();
        }

        $this->record = $this->getRecord()->fresh() ?? $this->getRecord();
        $this->fillForm();
    }
}
