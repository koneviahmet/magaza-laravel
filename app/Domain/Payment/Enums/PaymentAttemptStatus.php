<?php

declare(strict_types=1);

namespace App\Domain\Payment\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PaymentAttemptStatus: string implements HasColor, HasLabel
{
    case Created = 'created';
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Expired = 'expired';
    case Superseded = 'superseded';
    case NeedsReview = 'needs_review';
    case Refunded = 'refunded';

    public function isFinal(): bool
    {
        return in_array($this, [self::Succeeded, self::Failed, self::Expired, self::Refunded], true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Created => 'Oluşturuldu',
            self::Pending => 'Bekliyor',
            self::Succeeded => 'Başarılı',
            self::Failed => 'Başarısız',
            self::Expired => 'Süresi doldu',
            self::Superseded => 'Yeni denemeyle değişti',
            self::NeedsReview => 'İnceleme gerekli',
            self::Refunded => 'İade edildi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Succeeded => 'success',
            self::Failed, self::Expired => 'danger',
            self::NeedsReview => 'warning',
            default => 'gray',
        };
    }
}
