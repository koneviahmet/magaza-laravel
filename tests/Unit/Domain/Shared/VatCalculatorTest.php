<?php

declare(strict_types=1);

use App\Domain\Shared\Tax\VatCalculator;
use App\Domain\Shared\ValueObjects\Money;

it('extracts VAT from a gross price', function (): void {
    expect(VatCalculator::vatFromGross(Money::of(12000), 20)->amount)->toBe(2000)
        ->and(VatCalculator::vatFromGross(Money::of(129990), 20)->amount)->toBe(21665) // 21665.0
        ->and(VatCalculator::vatFromGross(Money::of(1000), 10)->amount)->toBe(91)      // 90.909 → 91
        ->and(VatCalculator::vatFromGross(Money::of(1000), 0)->amount)->toBe(0);
});

it('keeps net + vat equal to gross', function (int $gross, int $rate): void {
    $g = Money::of($gross);

    expect(VatCalculator::netFromGross($g, $rate)->add(VatCalculator::vatFromGross($g, $rate))->amount)->toBe($gross);
})->with([[12000, 20], [999, 20], [84950, 10], [1, 1], [45000, 0]]);

it('adds VAT to a net price', function (): void {
    expect(VatCalculator::grossFromNet(Money::of(10000), 20)->amount)->toBe(12000);
});

it('multiplies by ratio with half-up rounding', function (): void {
    expect(Money::of(100)->multiplyRatio(1, 3)->amount)->toBe(33)
        ->and(Money::of(100)->multiplyRatio(2, 3)->amount)->toBe(67);
});
