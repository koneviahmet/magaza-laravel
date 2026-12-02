<?php

declare(strict_types=1);

use App\Domain\Promotion\Engine\PromoContext;
use App\Domain\Promotion\Engine\PromoLine;
use App\Domain\Promotion\Engine\PromoResult;
use App\Domain\Promotion\Engine\PromotionEngine;
use App\Domain\Promotion\Engine\Rule;
use App\Domain\Promotion\Enums\ActionType;

function promoLine(int $key, int $price, int $qty = 1, array $cats = [], ?int $brand = null, bool $sale = false, ?int $product = null): PromoLine
{
    return new PromoLine($key, $product ?? $key, $cats, $brand, $price, $qty, $sale);
}

function promoRule(int $id, ActionType $action, array $config, array $extra = []): Rule
{
    return new Rule(...['id' => $id, 'label' => "K{$id}", 'action' => $action, 'config' => $config, ...$extra]);
}

function promoRun(array $lines, array $rules, int $shipping = 0, ?bool $first = null): PromoResult
{
    return (new PromotionEngine)->run(new PromoContext($lines, $shipping, $first), $rules);
}

it('applies a percentage to line totals, not rounded unit prices', function (): void {
    $r = promoRun([promoLine(1, 12990, 3)], [promoRule(1, ActionType::PercentageOff, ['percent' => 15])]);

    expect($r->lineDiscounts)->toBe([1 => 5846]); // 389,70 × %15 = 58,455 → 58,46
});

it('allocates a fixed discount across mixed VAT lines without losing a kuruş', function (): void {
    $r = promoRun([promoLine(1, 33333), promoLine(2, 16667), promoLine(3, 10000)], [promoRule(1, ActionType::FixedAmountOff, ['amount' => 10000])]);

    expect(array_sum($r->lineDiscounts))->toBe(10000)
        ->and($r->lineDiscounts[1])->toBeGreaterThan($r->lineDiscounts[2]);
});

it('never discounts more than the cart', function (): void {
    $r = promoRun([promoLine(1, 5000)], [promoRule(1, ActionType::FixedAmountOff, ['amount' => 10000])]);

    expect($r->total())->toBe(5000);
});

it('caps with the maximum discount', function (): void {
    $r = promoRun([promoLine(1, 100000), promoLine(2, 50000)], [promoRule(1, ActionType::PercentageOff, ['percent' => 50], ['maxDiscount' => 20000])]);

    expect($r->total())->toBe(20000)->and(array_sum($r->lineDiscounts))->toBe(20000);
});

it('makes the cheapest unit free in buy 3 pay 2', function (): void {
    $r = promoRun([promoLine(1, 30000, 2), promoLine(2, 10000, 1)], [promoRule(1, ActionType::BuyXPayY, ['buy' => 3, 'pay' => 2])]);
    expect($r->lineDiscounts)->toBe([2 => 10000]);

    $seven = promoRun([promoLine(1, 1000, 7)], [promoRule(1, ActionType::BuyXPayY, ['buy' => 3, 'pay' => 2])]);
    expect($seven->total())->toBe(2000);
});

it('discounts every nth unit and nothing for a single item', function (): void {
    $rule = promoRule(1, ActionType::NthItemDiscount, ['nth' => 2, 'percent' => 50]);

    expect(promoRun([promoLine(1, 10000)], [$rule])->total())->toBe(0)
        ->and(promoRun([promoLine(1, 10000, 4)], [$rule])->total())->toBe(10000)
        ->and(promoRun([promoLine(1, 20000), promoLine(2, 8000)], [$rule])->lineDiscounts)->toBe([2 => 4000]);
});

it('gives free shipping up to the shipping fee', function (): void {
    $r = promoRun([promoLine(1, 10000)], [promoRule(1, ActionType::FreeShipping, [])], shipping: 7990);

    expect($r->shippingDiscount)->toBe(7990)->and($r->lineDiscounts)->toBe([]);
});

it('limits scope to categories, brands and products and can skip sale items', function (): void {
    $lines = [promoLine(1, 10000, cats: [5]), promoLine(2, 10000, brand: 9), promoLine(3, 10000, cats: [5], sale: true), promoLine(4, 10000)];

    $r = promoRun($lines, [promoRule(1, ActionType::PercentageOff, ['percent' => 10], ['categoryIds' => [5], 'brandIds' => [9], 'excludeSaleItems' => true])]);

    expect(array_keys($r->lineDiscounts))->toBe([1, 2]);
});

it('checks conditions and reports reasons', function (): void {
    $lines = [promoLine(1, 10000, 2)];
    $r = promoRun($lines, [
        promoRule(1, ActionType::PercentageOff, ['percent' => 10], ['minSubtotal' => 50000, 'couponCode' => 'A']),
        promoRule(2, ActionType::PercentageOff, ['percent' => 10], ['minQuantity' => 3, 'couponCode' => 'B']),
        promoRule(3, ActionType::PercentageOff, ['percent' => 10], ['firstOrderOnly' => true, 'couponCode' => 'C']),
        promoRule(4, ActionType::PercentageOff, ['percent' => 10], ['productIds' => [99], 'couponCode' => 'D']),
    ], first: false);

    expect($r->total())->toBe(0)
        ->and($r->rejectionFor('A'))->toBe(PromotionEngine::MIN_SUBTOTAL)
        ->and($r->rejectionFor('B'))->toBe(PromotionEngine::MIN_QUANTITY)
        ->and($r->rejectionFor('C'))->toBe(PromotionEngine::FIRST_ORDER)
        ->and($r->rejectionFor('D'))->toBe(PromotionEngine::NO_ITEMS);
});

it('stacks combinable rules on the remaining amount', function (): void {
    $r = promoRun([promoLine(1, 10000)], [
        promoRule(1, ActionType::PercentageOff, ['percent' => 10]),
        promoRule(2, ActionType::FixedAmountOff, ['amount' => 1000], ['priority' => 200]),
    ]);

    expect($r->total())->toBe(2000)->and(count($r->applied))->toBe(2);
});

it('picks the better of the stack and an exclusive coupon for the customer', function (): void {
    $auto = promoRule(1, ActionType::PercentageOff, ['percent' => 10]);
    $small = promoRule(2, ActionType::FixedAmountOff, ['amount' => 500], ['exclusive' => true, 'couponCode' => 'KUCUK']);
    $big = promoRule(3, ActionType::FixedAmountOff, ['amount' => 3000], ['exclusive' => true, 'couponCode' => 'BUYUK']);

    $r1 = promoRun([promoLine(1, 10000)], [$auto, $small]);
    expect($r1->total())->toBe(1000)->and($r1->rejectionFor('KUCUK'))->toBe(PromotionEngine::NOT_COMBINABLE);

    $r2 = promoRun([promoLine(1, 10000)], [$auto, $big]);
    expect($r2->total())->toBe(3000)->and($r2->applied[0]['rule']->couponCode)->toBe('BUYUK');
});

it('is deterministic and keeps every invariant on random carts', function (int $seed): void {
    mt_srand($seed);
    $lines = [];
    for ($i = 1; $i <= mt_rand(1, 6); $i++) {
        $lines[] = promoLine($i, mt_rand(1, 500000), mt_rand(1, 5), cats: [mt_rand(1, 3)]);
    }
    $rules = [
        promoRule(1, ActionType::PercentageOff, ['percent' => mt_rand(1, 90)], ['categoryIds' => [1]]),
        promoRule(2, ActionType::FixedAmountOff, ['amount' => mt_rand(1, 900000)]),
        promoRule(3, ActionType::BuyXPayY, ['buy' => 3, 'pay' => 2], ['exclusive' => true]),
        promoRule(4, ActionType::NthItemDiscount, ['nth' => 2, 'percent' => 50]),
    ];
    $a = promoRun($lines, $rules);
    $b = promoRun($lines, array_reverse($rules));

    $subtotal = array_sum(array_map(fn ($l): int => $l->total(), $lines));
    expect($a->lineDiscounts)->toBe($b->lineDiscounts)
        ->and($a->total())->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual($subtotal);
    foreach ($lines as $l) {
        expect($a->lineDiscounts[$l->key] ?? 0)->toBeLessThanOrEqual($l->total());
    }
})->with(range(1, 25));

it('applies the highest reached tier of a tiered discount', function (): void {
    $tiers = ['tier1_min' => 50_000, 'tier1_percent' => 5, 'tier2_min' => 100_000, 'tier2_percent' => 10];
    $rule = promoRule(1, ActionType::TieredPercentage, $tiers);

    expect(promoRun([promoLine(1, 40_000)], [$rule])->total())->toBe(0)
        ->and(promoRun([promoLine(1, 40_000)], [$rule])->rejected[0]['reason'])->toBe(PromotionEngine::MIN_SUBTOTAL)
        ->and(promoRun([promoLine(1, 60_000)], [$rule])->total())->toBe(3_000)
        ->and(promoRun([promoLine(1, 60_000), promoLine(2, 40_000)], [$rule])->total())->toBe(10_000);
});

it('measures tiers on covered lines only and tells how much is missing for the next tier', function (): void {
    $rule = promoRule(1, ActionType::TieredPercentage, ['tier1_min' => 50_000, 'tier1_percent' => 5, 'tier2_min' => 100_000, 'tier2_percent' => 10], ['categoryIds' => [7]]);
    $lines = [promoLine(1, 60_000, cats: [7]), promoLine(2, 90_000)];
    $context = new PromoContext($lines, 0);

    expect(promoRun($lines, [$rule])->total())->toBe(3_000) // yalnızca 600 ₺ kapsamda → %5
        ->and((new PromotionEngine)->nextTier($context, [$rule]))->toBe(['missing' => 40_000, 'percent' => 10, 'label' => 'K1'])
        ->and((new PromotionEngine)->nextTier(new PromoContext([promoLine(1, 120_000, cats: [7])], 0), [$rule]))->toBeNull();
});
