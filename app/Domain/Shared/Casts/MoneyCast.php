<?php

declare(strict_types=1);

namespace App\Domain\Shared\Casts;

use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Kuruş (int) kolon ↔ Money. Para birimi sitenin para birimidir (satır başına tutulmaz).
 *
 * @implements CastsAttributes<Money|null, mixed>
 */
class MoneyCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        return $value === null ? null : Money::of((int) $value, store()->currency());
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?int
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof Money) {
            if ($value->currency !== store()->currency()) {
                throw new InvalidArgumentException("{$key}: mağaza para birimi dışında tutar kaydedilemez.");
            }

            return $value->amount;
        }

        if (is_int($value)) {
            return $value;
        }

        throw new InvalidArgumentException("{$key}: Money veya kuruş (int) bekleniyor.");
    }
}
