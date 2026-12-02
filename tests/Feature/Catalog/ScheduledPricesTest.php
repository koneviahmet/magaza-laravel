<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\RefreshScheduledPricesAction;
use App\Domain\Catalog\Actions\UpdateVariantPricingAction;
use App\Domain\Catalog\Events\ProductPriceChanged;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\VariantPriceHistory;
use App\Domain\Shared\ValueObjects\Money;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    $this->seed([CheckoutSeeder::class, DemoCatalogSeeder::class]);
    $this->product = Product::query()->where('has_variants', false)->whereHas('defaultVariant', fn ($q) => $q->whereNull('sale_price'))->orderBy('id')->firstOrFail();
    $this->variant = $this->product->defaultVariant()->firstOrFail();
});

it('updates list price and price history when a scheduled sale starts and ends', function (): void {
    $this->travelTo(now()->startOfMinute());
    resolve(RefreshScheduledPricesAction::class)->handle(); // başlangıç noktası

    $price = $this->variant->price;
    resolve(UpdateVariantPricingAction::class)->handle($this->variant, $price, Money::parse('1.000,00'), now()->addHour(), now()->addHours(3));
    expect($this->product->refresh()->min_price->amount)->toBe($price->amount); // henüz başlamadı

    $history = VariantPriceHistory::query()->where('product_variant_id', $this->variant->id)->count();
    Event::fake([ProductPriceChanged::class]);

    $this->travel(61)->minutes();
    expect(resolve(RefreshScheduledPricesAction::class)->handle())->toBe(1)
        ->and($this->product->refresh()->min_price->amount)->toBe(100_000)
        ->and(VariantPriceHistory::query()->where('product_variant_id', $this->variant->id)->count())->toBe($history + 1);
    Event::assertDispatched(ProductPriceChanged::class);

    // Aynı pencere ikinci kez işlenmez.
    expect(resolve(RefreshScheduledPricesAction::class)->handle())->toBe(0);

    $this->travel(2)->hours();
    resolve(RefreshScheduledPricesAction::class)->handle();
    expect($this->product->refresh()->min_price->amount)->toBe($price->amount)
        ->and(VariantPriceHistory::query()->where('product_variant_id', $this->variant->id)->latest('id')->first()->effective_price->amount)->toBe($price->amount);
});

it('is registered in the scheduler', function (): void {
    $this->artisan('schedule:list')->expectsOutputToContain('catalog:refresh-scheduled')->assertSuccessful();
});
