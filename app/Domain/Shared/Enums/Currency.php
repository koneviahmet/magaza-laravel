<?php

declare(strict_types=1);

namespace App\Domain\Shared\Enums;

/**
 * Desteklenen para birimleri (ISO 4217).
 *
 * Yeni para birimi eklemek için buraya bir case eklemek yeterlidir.
 */
enum Currency: string
{
    case TRY = 'TRY';
    case USD = 'USD';
    case EUR = 'EUR';
    case GBP = 'GBP';

    /** Alt birim basamak sayısı (kuruş, cent). */
    public function decimals(): int
    {
        return 2;
    }

    /** 1 ana birimdeki alt birim sayısı (TRY için 100 kuruş). */
    public function subunit(): int
    {
        return 10 ** $this->decimals();
    }

    public function symbol(): string
    {
        return match ($this) {
            self::TRY => '₺',
            self::USD => '$',
            self::EUR => '€',
            self::GBP => '£',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::TRY => 'Türk Lirası',
            self::USD => 'ABD Doları',
            self::EUR => 'Euro',
            self::GBP => 'İngiliz Sterlini',
        };
    }

    /** @return array<string, string> Form seçenekleri için [kod => etiket]. */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = "{$case->label()} ({$case->symbol()})";
        }

        return $options;
    }
}
