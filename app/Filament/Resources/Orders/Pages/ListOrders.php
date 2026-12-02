<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders\Pages;

use App\Domain\Order\Enums\OrderStatus;
use App\Domain\Order\Enums\PaymentStatus;
use App\Domain\Order\Models\Order;
use App\Filament\Resources\Orders\OrderResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    public function getTabs(): array
    {
        $count = fn (array $statuses): int => Order::query()->whereIn('status', $statuses)->count();

        return [
            'all' => Tab::make('Tümü'),
            'todo' => Tab::make('Hazırlanacak')->badge($count(['confirmed']) ?: null)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::Confirmed)),
            'preparing' => Tab::make('Hazırlanıyor')->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::Preparing)),
            'payment' => Tab::make('Ödeme bekleyen')->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::PendingPayment)),
            'shipped' => Tab::make('Kargoda')->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::Shipped)),
            'review' => Tab::make('İncelemede')->badge(($count(['on_hold']) + Order::query()->where('payment_status', PaymentStatus::NeedsReview)->count()) ?: null)
                ->modifyQueryUsing(fn (Builder $query) => $query->where(fn (Builder $w) => $w->where('status', OrderStatus::OnHold)->orWhere('payment_status', PaymentStatus::NeedsReview))),
            'closed' => Tab::make('Teslim / İptal / İade')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [OrderStatus::Delivered, OrderStatus::Cancelled, OrderStatus::Refunded])),
        ];
    }
}
