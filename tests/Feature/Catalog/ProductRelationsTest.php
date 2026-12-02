<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\SyncProductRelationsAction;
use App\Domain\Catalog\Enums\ProductRelationType;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Filament\Resources\Catalog\Products\Pages\EditProduct;
use App\Models\User;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CheckoutSeeder::class, DemoCatalogSeeder::class]);
    $published = Product::query()->where('status', ProductStatus::Published)->orderBy('id')->get();
    [$this->main, $this->accessory, $this->premium, $this->other] = $published->all();
    $this->draft = Product::query()->where('status', ProductStatus::Draft)->firstOrFail();
});

it('syncs relations in the given order, ignoring self, unknown ids and duplicates', function (): void {
    resolve(SyncProductRelationsAction::class)->handle($this->main, [
        'related' => [$this->other->id, $this->main->id, 999_999, $this->accessory->id, $this->other->id],
        'up_sell' => [$this->premium->id],
    ]);

    expect($this->main->relatedProducts(ProductRelationType::Related)->pluck('products.id')->all())->toBe([$this->other->id, $this->accessory->id])
        ->and(SyncProductRelationsAction::formState($this->main))->toBe(['related' => [$this->other->id, $this->accessory->id], 'cross_sell' => [], 'up_sell' => [$this->premium->id]]);

    // Verilmeyen tür olduğu gibi kalır, boş liste temizler.
    resolve(SyncProductRelationsAction::class)->handle($this->main, ['related' => []]);
    expect($this->main->relatedProducts(ProductRelationType::Related)->count())->toBe(0)
        ->and($this->main->relatedProducts(ProductRelationType::UpSell)->count())->toBe(1);
});

it('shows up-sell on the product page and hides unpublished products', function (): void {
    resolve(SyncProductRelationsAction::class)->handle($this->main, ['up_sell' => [$this->premium->id, $this->draft->id]]);

    $this->get('/urun/'.$this->main->slug)->assertOk()
        ->assertSee('Bir üst model')
        ->assertSee($this->premium->getTranslation('name', 'tr'))
        ->assertDontSee($this->draft->getTranslation('name', 'tr'));
});

it('suggests cross-sells in the cart, excluding products already in it', function (): void {
    resolve(SyncProductRelationsAction::class)->handle($this->main, ['cross_sell' => [$this->accessory->id, $this->other->id]]);
    $variant = $this->main->variants()->where('is_active', true)->firstOrFail();

    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $variant->id]));
    $this->get('/sepet')->assertOk()->assertSee('Bunlarla birlikte iyi gider')->assertSee($this->accessory->getTranslation('name', 'tr'));

    keepCartCookie($this, $this->post('/sepet', ['variant_id' => $this->accessory->defaultVariant()->value('id')]));
    $html = $this->get('/sepet')->assertOk()->getContent();
    expect(substr_count($html, 'Bunlarla birlikte iyi gider'))->toBe(1)
        ->and(str_contains(explode('Bunlarla birlikte iyi gider', $html)[1], (string) $this->accessory->getTranslation('name', 'tr')))->toBeFalse();
});

it('saves relations from the product edit form', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    Livewire::test(EditProduct::class, ['record' => $this->main->getRouteKey()])
        ->assertSet('data.relations.related', [])
        ->set('data.relations.cross_sell', [$this->accessory->id])
        ->call('save')
        ->assertHasNoErrors();

    expect($this->main->relatedProducts(ProductRelationType::CrossSell)->pluck('products.id')->all())->toBe([$this->accessory->id]);
});
