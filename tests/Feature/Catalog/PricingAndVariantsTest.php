<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\DeleteVariantAction;
use App\Domain\Catalog\Actions\GenerateVariantsAction;
use App\Domain\Catalog\Actions\UpdateVariantPricingAction;
use App\Domain\Catalog\Enums\AttributeType;
use App\Domain\Catalog\Exceptions\CatalogRuleViolation;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\VariantPriceHistory;
use App\Domain\Shared\ValueObjects\Money;
use App\Settings\CatalogSettings;
use Database\Seeders\CatalogAttributesSeeder;

beforeEach(fn () => $this->seed(CatalogAttributesSeeder::class));

function axis(string $code, int $take = 2): array
{
    $attribute = Attribute::query()->where('code', $code)->firstOrFail();

    return [$attribute->id => $attribute->values()->take($take)->pluck('id')->all()];
}

it('records price history when the price changes', function (): void {
    $variant = makeProduct()->defaultVariant;

    resolve(UpdateVariantPricingAction::class)->handle($variant, Money::parse('900'), Money::parse('750'));

    $history = VariantPriceHistory::query()->where('product_variant_id', $variant->id)->latest('id')->first();
    expect($history->effective_price->amount)->toBe(75000)
        ->and(VariantPriceHistory::query()->where('product_variant_id', $variant->id)->count())->toBe(2);
});

it('rejects a sale price that is not lower', function (): void {
    resolve(UpdateVariantPricingAction::class)->handle(makeProduct()->defaultVariant, Money::parse('100'), Money::parse('100'));
})->throws(CatalogRuleViolation::class);

it('applies sale prices only inside the date range', function (): void {
    $variant = makeProduct()->defaultVariant;
    resolve(UpdateVariantPricingAction::class)->handle($variant, Money::parse('1000'), Money::parse('800'), now()->addDay(), now()->addDays(3));

    expect($variant->pricing()->effective()->amount)->toBe(100000)
        ->and($variant->pricing()->effective(now()->addDays(2))->amount)->toBe(80000)
        ->and($variant->pricing()->discountPercent(now()->addDays(2)))->toBe(20);
});

it('calculates VAT inside gross prices', function (): void {
    $variant = makeProduct(variant: ['price' => Money::parse('1.200,00')])->defaultVariant;

    expect($variant->pricing()->vat()->amount)->toBe(20000);
});

it('generates the cartesian product of variant axes', function (): void {
    $product = makeProduct();

    $count = resolve(GenerateVariantsAction::class)->handle($product, axis('bead_size') + axis('tassel_color'), Money::parse('1500'), 2);

    expect($count)->toBe(4)
        ->and($product->fresh()->has_variants)->toBeTrue()
        ->and($product->variants()->where('is_active', true)->count())->toBe(4)
        ->and($product->variants()->where('is_default', true)->where('is_active', true)->count())->toBe(1)
        ->and($product->fresh()->in_stock)->toBeTrue();
});

it('skips existing combinations', function (): void {
    $product = makeProduct();
    $action = resolve(GenerateVariantsAction::class);
    $action->handle($product, axis('bead_size'), Money::parse('1500'));

    expect($action->handle($product, axis('bead_size', 3), Money::parse('1500')))->toBe(1);
});

it('limits combinations', function (): void {
    resolve(CatalogSettings::class)->fill(['max_variant_combinations' => 3])->save();

    resolve(GenerateVariantsAction::class)->handle(makeProduct(), axis('bead_size') + axis('tassel_color'), Money::parse('1500'));
})->throws(CatalogRuleViolation::class);

it('only allows variant option attributes as axes', function (): void {
    resolve(GenerateVariantsAction::class)->handle(makeProduct(), axis('material'), Money::parse('1500'));
})->throws(CatalogRuleViolation::class);

it('never deletes the last active variant', function (): void {
    resolve(DeleteVariantAction::class)->handle(makeProduct()->defaultVariant);
})->throws(CatalogRuleViolation::class);

it('keeps min and max price in sync', function (): void {
    $product = makeProduct();
    resolve(GenerateVariantsAction::class)->handle($product, axis('bead_size'), Money::parse('1000'));
    $expensive = $product->variants()->where('is_active', true)->orderByDesc('position')->first();

    resolve(UpdateVariantPricingAction::class)->handle($expensive, Money::parse('2000'));

    $product->refresh();
    expect($product->min_price->amount)->toBe(100000)->and($product->max_price->amount)->toBe(200000);
});

it('stores attribute types correctly', function (): void {
    expect(Attribute::query()->where('code', 'weight')->first()->type)->toBe(AttributeType::Number);
});
