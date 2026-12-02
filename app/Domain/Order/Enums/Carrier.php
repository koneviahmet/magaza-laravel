<?php

declare(strict_types=1);

namespace App\Domain\Order\Enums;

use Filament\Support\Contracts\HasLabel;

enum Carrier: string implements HasLabel
{
    case Yurtici = 'yurtici';
    case Aras = 'aras';
    case Mng = 'mng';
    case Surat = 'surat';
    case HepsiJet = 'hepsijet';
    case Ptt = 'ptt';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Yurtici => 'Yurtiçi Kargo',
            self::Aras => 'Aras Kargo',
            self::Mng => 'MNG Kargo',
            self::Surat => 'Sürat Kargo',
            self::HepsiJet => 'HepsiJet',
            self::Ptt => 'PTT Kargo',
            self::Other => 'Diğer',
        };
    }
}
