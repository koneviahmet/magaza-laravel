<?php

declare(strict_types=1);

namespace App\Domain\Order\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentStatus: string implements HasLabel
{
    case Pending = 'pending';
    case AwaitingTransfer = 'awaiting_transfer';
    case CodPending = 'cod_pending';
    case NeedsReview = 'needs_review';
    case Paid = 'paid';
    case Failed = 'failed';
    case Refunded = 'refunded';
    case PartiallyRefunded = 'partially_refunded';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Bekleniyor',
            self::AwaitingTransfer => 'Havale bekleniyor',
            self::CodPending => 'Kapıda tahsil edilecek',
            self::NeedsReview => 'İnceleme gerekli',
            self::Paid => 'Ödendi',
            self::Failed => 'Başarısız',
            self::Refunded => 'İade edildi',
            self::PartiallyRefunded => 'Kısmi iade',
        };
    }
}
