<?php

declare(strict_types=1);

namespace App\Domain\Customer\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum CustomerStatus: string implements HasColor, HasLabel
{
    case Active = 'active';
    case Suspended = 'suspended';
    case PendingDeletion = 'pending_deletion';
    case Anonymized = 'anonymized';

    public function canLogIn(): bool
    {
        return $this === self::Active || $this === self::PendingDeletion; // bekleyen silmede girişte iptal teklif edilir
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Suspended => 'Askıya alındı',
            self::PendingDeletion => 'Silinmeyi bekliyor',
            self::Anonymized => 'Silindi (anonim)',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Suspended => 'danger',
            self::PendingDeletion => 'warning',
            self::Anonymized => 'gray',
        };
    }
}
