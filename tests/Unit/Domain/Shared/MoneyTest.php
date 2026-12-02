<?php

declare(strict_types=1);

use App\Domain\Shared\Enums\Currency;
use App\Domain\Shared\Exceptions\CurrencyMismatchException;
use App\Domain\Shared\ValueObjects\Money;

it('stores amounts as integer minor units', function (): void {
    $money = Money::of(12990);

    expect($money->amount)->toBe(12990)
        ->and($money->currency)->toBe(Currency::TRY)
        ->and($money->toDecimal())->toBe('129.90');
});

it('parses decimal strings without float errors', function (string $input, int $expected): void {
    expect(Money::parse($input)->amount)->toBe($expected);
})->with([
    ['129.90', 12990],
    ['0.1', 10],
    ['1.299,90', 129990],
    ['₺ 49,99', 4999],
    ['10.005', 1001],   // yarım yukarı
    ['10.004', 1000],
    ['-5.50', -550],
    ['100', 10000],
]);

it('parses integers as major units', function (): void {
    expect(Money::parse(25)->amount)->toBe(2500);
});

it('rejects invalid input', function (): void {
    Money::parse('abc');
})->throws(InvalidArgumentException::class);

it('adds, subtracts and multiplies', function (): void {
    $a = Money::of(1000);
    $b = Money::of(250);

    expect($a->add($b)->amount)->toBe(1250)
        ->and($a->subtract($b)->amount)->toBe(750)
        ->and($b->multiply(3)->amount)->toBe(750);
});

it('is immutable', function (): void {
    $a = Money::of(1000);
    $a->add(Money::of(500));

    expect($a->amount)->toBe(1000);
});

it('calculates percentages with half-up rounding', function (): void {
    expect(Money::of(10000)->percentage(20)->amount)->toBe(2000)
        ->and(Money::of(999)->percentage(10)->amount)->toBe(100)   // 99.9 → 100
        ->and(Money::of(12345)->percentage('12.5')->amount)->toBe(1543); // 1543.125 → 1543
});

it('allocates without losing a cent', function (): void {
    $parts = Money::of(10000)->allocate(1, 1, 1);

    expect(array_map(fn (Money $m): int => $m->amount, $parts))->toBe([3334, 3333, 3333])
        ->and(array_sum(array_map(fn (Money $m): int => $m->amount, $parts)))->toBe(10000);
});

it('refuses to mix currencies', function (): void {
    Money::of(100, Currency::TRY)->add(Money::of(100, Currency::USD));
})->throws(CurrencyMismatchException::class);

it('compares amounts', function (): void {
    expect(Money::of(200)->greaterThan(Money::of(100)))->toBeTrue()
        ->and(Money::of(100)->lessThan(Money::of(200)))->toBeTrue()
        ->and(Money::of(100)->equals(Money::of(100)))->toBeTrue()
        ->and(Money::of(100, 'USD')->equals(Money::of(100)))->toBeFalse()
        ->and(Money::zero()->isZero())->toBeTrue();
});

it('formats in Turkish locale', function (): void {
    $formatted = Money::of(129990)->format('tr_TR');

    expect($formatted)->toContain('1.299,90')->toContain('₺');
});
