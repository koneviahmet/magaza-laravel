<?php

declare(strict_types=1);

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\VariantPriceHistory;
use App\Filament\Clusters\Settings\Pages\ManageCommerceSettings;
use App\Filament\Resources\Catalog\Products\Pages\CreateProduct;
use App\Filament\Resources\Catalog\Products\Pages\EditProduct;
use App\Filament\Widgets\LowStockWidget;
use App\Models\User;
use App\Settings\CommerceSettings;
use Database\Seeders\CatalogAttributesSeeder;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

it('lets editors manage the catalog and blocks support staff', function (string $state, int $status): void {
    $this->seed(CatalogAttributesSeeder::class);
    $this->actingAs(User::factory()->{$state}()->create());

    foreach (['urunler', 'urunler/create', 'kategoriler', 'markalar', 'ozellikler', 'rozetler', 'yorumlar'] as $page) {
        $this->get("/yonetim/{$page}")->assertStatus($status);
    }
})->with([['editor', 200], ['admin', 200], ['support', 403]]);

it('opens the edit page of a product with variants', function (): void {
    $this->seed(DemoCatalogSeeder::class);
    $this->actingAs(User::factory()->admin()->create());

    $this->get('/yonetim/urunler/'.Product::query()->where('has_variants', true)->value('id').'/edit')->assertOk()->assertSee('Varyantlar');
    $this->get('/yonetim')->assertOk();
    Livewire::test(LowStockWidget::class)->assertSee('Kuka Tesbih');
});

it('creates a product from the panel form with a Turkish price', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    Livewire::test(CreateProduct::class)
        ->set('data.name', 'Panelden Tesbih')
        ->set('data.vat_rate', 20)
        ->set('data.default_variant.price', '1.299,90')
        ->set('data.default_variant.stock', 3)
        ->set('data.status', 'published')
        ->call('create')
        ->assertHasNoErrors();

    $product = Product::query()->where('slug', 'panelden-tesbih')->firstOrFail();
    expect($product->defaultVariant->price->amount)->toBe(129990)
        ->and($product->defaultVariant->stock_quantity)->toBe(3)
        ->and($product->isPublished())->toBeTrue();
});

it('locks the currency once products exist', function (): void {
    makeProduct();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(ManageCommerceSettings::class)
        ->set('data.currency', 'USD')
        ->call('save');

    expect(resolve(CommerceSettings::class)->refresh()->currency)->toBe('TRY');
});

it('loads the demo catalog', function (): void {
    $this->seed(DemoCatalogSeeder::class);

    expect(Product::query()->published()->count())->toBe(4)
        ->and(Product::query()->where('has_variants', true)->first()->variants()->where('is_active', true)->count())->toBe(4);
});

it('edits a simple product price and records history', function (): void {
    $product = makeProduct();
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->assertSet('data.default_variant.price', '1000,00')
        ->set('data.default_variant.price', '850,50')
        ->call('save')
        ->assertHasNoErrors();

    expect($product->defaultVariant()->first()->price->amount)->toBe(85050)
        ->and(VariantPriceHistory::query()->count())->toBe(2);
});
