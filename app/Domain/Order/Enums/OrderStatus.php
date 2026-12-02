<?php

declare(strict_types=1);

namespace App\Domain\Order\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Sipariş durumları ve izinli geçişler (tek kaynak). Ödeme durumu ayrıdır (payment_status).
 */
enum OrderStatus: string implements HasColor, HasLabel
{
    case PendingPayment = 'pending_payment';
    case Confirmed = 'confirmed';
    case OnHold = 'on_hold';
    case Preparing = 'preparing';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    /**
     * Kimden → [kime => izinli aktörler]. Tanımlı olmayan her geçiş reddedilir.
     *
     * @return array<string, array<string, list<string>>>
     */
    public static function transitions(): array
    {
        return [
            'pending_payment' => ['confirmed' => ['gateway', 'admin'], 'cancelled' => ['customer', 'admin', 'system'], 'on_hold' => ['gateway', 'system', 'admin']],
            'confirmed' => ['preparing' => ['admin'], 'on_hold' => ['admin', 'system'], 'cancelled' => ['admin', 'customer']],
            'on_hold' => ['confirmed' => ['admin'], 'cancelled' => ['admin']],
            'preparing' => ['shipped' => ['admin', 'system'], 'on_hold' => ['admin'], 'cancelled' => ['admin']],
            'shipped' => ['delivered' => ['admin', 'system'], 'cancelled' => ['admin']],
            'delivered' => ['refunded' => ['admin', 'system']],
            'cancelled' => ['confirmed' => ['system']], // yalnızca geç ödeme ile yeniden onay
            'refunded' => [],
        ];
    }

    public function canTransitionTo(self $to, string $actor): bool
    {
        return in_array($actor, self::transitions()[$this->value][$to->value] ?? [], true);
    }

    /** @return list<self> */
    public function nextFor(string $actor): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $to): bool => $this->canTransitionTo($to, $actor),
        ));
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Cancelled, self::Refunded], true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::PendingPayment => 'Ödeme bekleniyor',
            self::Confirmed => 'Onaylandı',
            self::OnHold => 'İncelemede',
            self::Preparing => 'Hazırlanıyor',
            self::Shipped => 'Kargoda',
            self::Delivered => 'Teslim edildi',
            self::Cancelled => 'İptal edildi',
            self::Refunded => 'İade edildi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PendingPayment, self::OnHold => 'warning',
            self::Confirmed, self::Preparing => 'info',
            self::Shipped => 'primary',
            self::Delivered => 'success',
            self::Cancelled, self::Refunded => 'danger',
        };
    }
}
