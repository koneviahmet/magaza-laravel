<?php

declare(strict_types=1);

namespace App\Domain\Order\Enums;

use Filament\Support\Contracts\HasLabel;

enum ReturnReason: string implements HasLabel
{
    case Withdrawal = 'withdrawal';
    case Defective = 'defective';
    case WrongItem = 'wrong_item';
    case Damaged = 'damaged_in_shipping';
    case NotAsDescribed = 'not_as_described';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Withdrawal => 'Cayma hakkı (fikrimi değiştirdim)',
            self::Defective => 'Kusurlu ürün',
            self::WrongItem => 'Yanlış ürün gönderildi',
            self::Damaged => 'Kargoda hasar gördü',
            self::NotAsDescribed => 'Açıklamadaki gibi değil',
            self::Other => 'Diğer',
        };
    }
}
