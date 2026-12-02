<?php

declare(strict_types=1);

namespace App\Domain\Shipping;

use App\Domain\Shared\Models\Province;
use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Shipping\Data\ShippingQuote;
use App\Domain\Shipping\Enums\ShippingCalculatorType;
use App\Domain\Shipping\Models\ShippingMethod;

/**
 * Teslimat iline ve sepete göre uygun kargo yöntemlerini fiyatlar.
 * Hesaplayıcılar: sabit, ağırlık kademeli, bölge/il. "X TL üzeri ücretsiz" ara toplama (KDV dahil) bakar.
 */
final class ShippingQuoter
{
    /** @return list<ShippingQuote> */
    public function available(Money $subtotal, int $weightGrams, ?int $provinceId): array
    {
        $quotes = [];

        foreach (ShippingMethod::query()->where('is_active', true)->orderBy('sort_order')->get() as $method) {
            $quote = $this->quote($method, $subtotal, $weightGrams, $provinceId);
            if ($quote instanceof ShippingQuote) {
                $quotes[] = $quote;
            }
        }

        return $quotes;
    }

    public function quote(ShippingMethod $method, Money $subtotal, int $weightGrams, ?int $provinceId): ?ShippingQuote
    {
        if (! $method->is_active) {
            return null;
        }

        if ($provinceId !== null && $method->allowed_province_ids !== null && $method->allowed_province_ids !== []
            && ! in_array($provinceId, array_map(intval(...), $method->allowed_province_ids), true)) {
            return null;
        }

        if ($method->min_order_amount !== null && $subtotal->lessThan($method->min_order_amount)) {
            return null;
        }

        if ($method->max_order_amount !== null && $subtotal->greaterThan($method->max_order_amount)) {
            return null;
        }

        $currency = store()->currency();

        if ($method->free_over_amount !== null && ! $subtotal->lessThan($method->free_over_amount)) {
            return new ShippingQuote($method, Money::zero($currency), $method->vat_rate, true);
        }

        $amount = $this->calculate($method, $weightGrams, $provinceId);

        return $amount === null ? null : new ShippingQuote($method, Money::of($amount, $currency), $method->vat_rate, $amount === 0);
    }

    private function calculate(ShippingMethod $method, int $weightGrams, ?int $provinceId): ?int
    {
        $config = $method->config;

        return match ($method->calculator) {
            ShippingCalculatorType::Flat => (int) ($config['amount'] ?? 0),
            ShippingCalculatorType::Weight => $this->byWeight($config, $weightGrams),
            ShippingCalculatorType::Region => $this->byRegion($config, $provinceId),
        };
    }

    /** @param array<string, mixed> $config */
    private function byWeight(array $config, int $grams): ?int
    {
        $brackets = collect((array) ($config['brackets'] ?? []))->sortBy('max_grams')->values();

        foreach ($brackets as $bracket) {
            if ($grams <= (int) $bracket['max_grams']) {
                return (int) $bracket['amount'];
            }
        }

        $last = $brackets->last();
        if ($last === null) {
            return null;
        }

        $extraKg = (int) ceil(($grams - (int) $last['max_grams']) / 1000);

        return (int) $last['amount'] + $extraKg * (int) ($config['per_extra_kg'] ?? 0);
    }

    /** @param array<string, mixed> $config */
    private function byRegion(array $config, ?int $provinceId): ?int
    {
        if ($provinceId !== null && isset($config['provinces'][(string) $provinceId])) {
            return (int) $config['provinces'][(string) $provinceId];
        }

        $region = $provinceId !== null ? Province::query()->whereKey($provinceId)->value('region') : null;
        if ($region !== null && isset($config['regions'][$region])) {
            return (int) $config['regions'][$region];
        }

        return isset($config['default']) ? (int) $config['default'] : null;
    }
}
