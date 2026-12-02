<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\RecordStockMovementAction;
use App\Domain\Catalog\Enums\StockMovementType;
use App\Domain\Catalog\Events\ProductBackInStock;
use App\Domain\Catalog\Events\StockDepleted;
use App\Domain\Catalog\Events\StockLow;
use App\Domain\Catalog\Exceptions\InsufficientStockException;
use App\Domain\Catalog\Models\StockMovement;
use Illuminate\Support\Facades\Event;

it('records the initial stock as a movement', function (): void {
    $variant = makeProduct()->defaultVariant;

    expect($variant->stock_quantity)->toBe(5)
        ->and(StockMovement::query()->where('product_variant_id', $variant->id)->first()->type)->toBe(StockMovementType::Initial);
});

it('adds and removes stock with an audit trail', function (): void {
    $variant = makeProduct()->defaultVariant;
    $action = resolve(RecordStockMovementAction::class);

    $action->handle($variant, 3, StockMovementType::Restock, 'Tedarik');
    $movement = $action->handle($variant, -2, StockMovementType::Adjustment, 'Kırık');

    expect($variant->fresh()->stock_quantity)->toBe(6)
        ->and($movement->quantity_after)->toBe(6);
});

it('refuses to go below zero without backorder', function (): void {
    $variant = makeProduct()->defaultVariant;

    resolve(RecordStockMovementAction::class)->handle($variant, -6, StockMovementType::Sale);
})->throws(InsufficientStockException::class);

it('allows negative stock when backorder is enabled', function (): void {
    $variant = makeProduct(variant: ['allow_backorder' => true])->defaultVariant;

    resolve(RecordStockMovementAction::class)->handle($variant, -7, StockMovementType::Sale);

    expect($variant->fresh()->stock_quantity)->toBe(-2);
});

it('sets the level by counting', function (): void {
    $variant = makeProduct()->defaultVariant;

    $movement = resolve(RecordStockMovementAction::class)->setLevel($variant, 12);

    expect($movement->quantity)->toBe(7)->and($variant->fresh()->stock_quantity)->toBe(12);
});

it('fires low, depleted and back in stock events once', function (): void {
    $variant = makeProduct()->defaultVariant; // stok 5, eşik 3
    Event::fake([StockLow::class, StockDepleted::class, ProductBackInStock::class]);
    $action = resolve(RecordStockMovementAction::class);

    $action->handle($variant, -2, StockMovementType::Sale); // 3 → düşük
    $action->handle($variant, -1, StockMovementType::Sale); // 2 → tekrar yok
    $action->handle($variant, -2, StockMovementType::Sale); // 0 → tükendi
    $action->handle($variant, 4, StockMovementType::Restock); // 4 → geri geldi

    Event::assertDispatchedTimes(StockLow::class, 1);
    Event::assertDispatchedTimes(StockDepleted::class, 1);
    Event::assertDispatchedTimes(ProductBackInStock::class, 1);
});

it('keeps stock movements append-only', function (): void {
    makeProduct();
    StockMovement::query()->firstOrFail()->delete();
})->throws(LogicException::class);

it('updates the product in_stock flag', function (): void {
    $product = makeProduct(variant: ['stock' => 1]);

    resolve(RecordStockMovementAction::class)->handle($product->defaultVariant, -1, StockMovementType::Sale);

    expect($product->fresh()->in_stock)->toBeFalse();
});
