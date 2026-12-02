<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\CategoryActions;
use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Content\Actions\SaveContentAction;
use App\Domain\Content\Models\Menu;
use App\Domain\Shared\ValueObjects\Money;
use App\Support\Theme\ThemeManager;
use App\Support\Theme\ThemeServiceProvider;
use Database\Seeders\CheckoutSeeder;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->seed(CheckoutSeeder::class);
    $this->dir = base_path('themes/test-sablon');
    File::ensureDirectoryExists("{$this->dir}/views/templates");
    File::put("{$this->dir}/theme.json", json_encode([
        'name' => 'Test Şablon', 'slug' => 'test-sablon', 'version' => '1.0.0', 'parent' => 'sade',
        'templates' => ['page' => ['landing' => 'Açılış sayfası']],
        'menus' => ['sosyal' => 'Sosyal bağlantılar'],
    ]));
    File::put("{$this->dir}/views/templates/page-landing.blade.php", '<p id="sablon">landing {{ $title }}</p>');
    File::put("{$this->dir}/views/templates/product-cat-kehribar.blade.php", '<p id="sablon">kehribar ürünü {{ $product->card->name }}</p>');
    File::put("{$this->dir}/views/templates/category-kehribar.blade.php", '<p id="sablon">kehribar kategorisi</p>');
    resolve(ThemeManager::class)->repository()->flush();
    resolve(ThemeManager::class)->activate('test-sablon');
    ThemeServiceProvider::apply();
});

afterEach(function (): void {
    File::deleteDirectory($this->dir);
    resolve(ThemeManager::class)->activate(null);
    resolve(ThemeManager::class)->repository()->flush();
});

it('picks the most specific template and falls back to the default page view', function (): void {
    $kehribar = resolve(CategoryActions::class)->save(['name' => 'Kehribar']);
    $damla = resolve(CategoryActions::class)->save(['name' => 'Damla', 'parent_id' => $kehribar->id]);
    $p = makeProduct(['name' => 'Şablon Tesbih', 'primary_category_id' => $kehribar->id, 'categories' => [$kehribar->id]], ['price' => Money::parse('10,00'), 'stock' => 1]);
    resolve(PublishProductAction::class)->handle($p);
    $other = makeProduct(['name' => 'Diğer Tesbih'], ['price' => Money::parse('10,00'), 'stock' => 1]);
    resolve(PublishProductAction::class)->handle($other);

    $this->get('/urun/'.$p->slug)->assertOk()->assertSee('kehribar ürünü Şablon Tesbih');
    $this->get('/urun/'.$other->slug)->assertOk()->assertDontSee('id="sablon"', false);
    $this->get('/kategori/kehribar')->assertOk()->assertSee('kehribar kategorisi');
    $this->get('/kategori/damla')->assertOk()->assertSee('kehribar kategorisi'); // üst kategorinin şablonu

    $page = resolve(SaveContentAction::class)->page(null, ['title' => 'Kampanya', 'body' => '<p>x</p>', 'template' => 'landing', 'is_published' => true]);
    $this->get($page->url())->assertOk()->assertSee('landing Kampanya');

    expect(resolve(ThemeManager::class)->templates('page'))->toBe(['landing' => 'Açılış sayfası'])
        ->and(Menu::locations())->toHaveKey('sosyal');
});
