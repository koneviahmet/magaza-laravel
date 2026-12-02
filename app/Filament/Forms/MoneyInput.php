<?php

declare(strict_types=1);

namespace App\Filament\Forms;

use App\Domain\Shared\ValueObjects\Money;
use Filament\Forms\Components\TextInput;

/**
 * TL tutar alanı: "1.299,90" yazılır, Money olarak kaydedilir (float yok).
 */
final class MoneyInput
{
    public static function make(string $name): TextInput
    {
        return TextInput::make($name)
            ->prefix(fn (): string => store()->currency()->symbol())
            ->placeholder('0,00')
            ->rule('regex:/^\d{1,3}(\.?\d{3})*(,\d{1,2})?$|^\d+([.,]\d{1,2})?$/')
            ->validationMessages(['regex' => 'Geçerli bir tutar girin (örn. 1.299,90).'])
            ->afterStateHydrated(fn (TextInput $component, mixed $state): TextInput => $component->state(self::toInput($state)))
            ->dehydrateStateUsing(fn (mixed $state): ?Money => self::fromInput($state));
    }

    public static function toInput(mixed $state): ?string
    {
        if ($state instanceof Money) {
            return str_replace('.', ',', $state->toDecimal());
        }

        if (is_int($state)) {
            return str_replace('.', ',', Money::of($state, store()->currency())->toDecimal());
        }

        return is_string($state) ? $state : null;
    }

    public static function fromInput(mixed $state): ?Money
    {
        if ($state instanceof Money) {
            return $state;
        }

        if ($state === null || $state === '') {
            return null;
        }

        $value = (string) $state;

        // "1299.90" (nokta ondalık, 1-2 basamak) → virgüle çevir; aksi halde nokta binlik ayırıcıdır.
        if (! str_contains($value, ',') && preg_match('/\.\d{1,2}$/', $value)) {
            $value = str_replace('.', ',', $value);
        }

        return Money::parse(str_contains($value, ',') ? $value : $value.',00', store()->currency());
    }
}
