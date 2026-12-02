<?php

declare(strict_types=1);

namespace App\Domain\Order\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ReturnStatus: string implements HasColor, HasLabel
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Received = 'received';
    case Refunded = 'refunded';
    case Closed = 'closed';

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::Requested => [self::Approved, self::Rejected],
            self::Approved => [self::Received, self::Closed],
            self::Received => [self::Refunded, self::Closed],
            self::Refunded, self::Rejected => [self::Closed],
            self::Closed => [],
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Requested => 'Talep alındı',
            self::Approved => 'Onaylandı — ürünü gönderin',
            self::Rejected => 'Reddedildi',
            self::Received => 'Ürün teslim alındı',
            self::Refunded => 'İade edildi',
            self::Closed => 'Kapandı',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Requested => 'warning',
            self::Approved, self::Received => 'info',
            self::Refunded => 'success',
            self::Rejected, self::Closed => 'gray',
        };
    }
}
