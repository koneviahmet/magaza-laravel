<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Enums;

use Filament\Support\Contracts\HasLabel;

enum AttributeType: string implements HasLabel
{
    case Select = 'select';
    case Multiselect = 'multiselect';
    case Number = 'number';
    case Text = 'text';
    case Boolean = 'boolean';

    public function getLabel(): string
    {
        return match ($this) {
            self::Select => 'Seçim',
            self::Multiselect => 'Çoklu seçim',
            self::Number => 'Sayı',
            self::Text => 'Metin',
            self::Boolean => 'Evet / Hayır',
        };
    }

    public function hasValues(): bool
    {
        return in_array($this, [self::Select, self::Multiselect], true);
    }
}
