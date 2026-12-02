<?php

declare(strict_types=1);

use App\Domain\Shared\ValueObjects\Money;
use App\Domain\Shipping\Enums\ShippingCalculatorType;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Domain\Shipping\ShippingQuoter;
use Database\Seeders\CheckoutSeeder;

beforeEach(function (): void {
    $this->seed(CheckoutSeeder::class); // iller ve bölgeler
    $this->quoter = resolve(ShippingQuoter::class);
});

function method(ShippingCalculatorType $type, array $config, array $extra = []): ShippingMethod
{
    $m = new ShippingMethod;
    $m->forceFill(['name' => ['tr' => 'Test'], 'calculator' => $type, 'config' => $config, 'is_active' => true, 'vat_rate' => 20, ...$extra]);

    return $m;
}

function quoteAmount(ShippingMethod $m, string $subtotal = '100', int $grams = 0, ?int $province = 34): ?int
{
    return resolve(ShippingQuoter::class)->quote($m, Money::parse($subtotal), $grams, $province)?->amount->amount;
}

it('charges a flat fee and is free from the threshold upwards', function (): void {
    $flat = method(ShippingCalculatorType::Flat, ['amount' => 7990], ['free_over_amount' => Money::parse('1.500,00')]);

    expect(quoteAmount($flat, '1.499,99'))->toBe(7990)
        ->and(quoteAmount($flat, '1.500,00'))->toBe(0)
        ->and($this->quoter->quote($flat, Money::parse('1.500,00'), 0, 34)->isFree)->toBeTrue();
});

it('prices by weight brackets and adds every started extra kilogram', function (): void {
    $weight = method(ShippingCalculatorType::Weight, [
        'brackets' => [['max_grams' => 2000, 'amount' => 9000], ['max_grams' => 500, 'amount' => 5000]],
        'per_extra_kg' => 1500,
    ]);

    expect(quoteAmount($weight, grams: 300))->toBe(5000)
        ->and(quoteAmount($weight, grams: 500))->toBe(5000)
        ->and(quoteAmount($weight, grams: 501))->toBe(9000)
        ->and(quoteAmount($weight, grams: 2001))->toBe(10500)   // 1 kg başladı
        ->and(quoteAmount($weight, grams: 3001))->toBe(12000);  // 2 kg başladı

    expect(quoteAmount(method(ShippingCalculatorType::Weight, []), grams: 100))->toBeNull();
});

it('prices by province, then region, then default', function (): void {
    $region = method(ShippingCalculatorType::Region, ['default' => 14990, 'provinces' => ['34' => 9990]]);

    expect(quoteAmount($region, province: 34))->toBe(9990)
        ->and(quoteAmount($region, province: 6))->toBe(14990)
        ->and(quoteAmount(method(ShippingCalculatorType::Region, []), province: 6))->toBeNull();
});

it('respects allowed provinces, order limits and inactive methods', function (): void {
    $limited = method(ShippingCalculatorType::Flat, ['amount' => 5000], [
        'allowed_province_ids' => [34, 41], 'min_order_amount' => Money::parse('100,00'), 'max_order_amount' => Money::parse('5.000,00'),
    ]);

    expect(quoteAmount($limited, '200', province: 34))->toBe(5000)
        ->and(quoteAmount($limited, '200', province: 6))->toBeNull()
        ->and(quoteAmount($limited, '99,99'))->toBeNull()
        ->and(quoteAmount($limited, '5.000,01'))->toBeNull()
        ->and(quoteAmount(method(ShippingCalculatorType::Flat, ['amount' => 1], ['is_active' => false])))->toBeNull();
});
