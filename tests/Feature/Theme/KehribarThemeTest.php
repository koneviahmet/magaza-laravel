<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\PublishProductAction;
use App\Domain\Content\Actions\SaveContentAction;
use App\Domain\Content\Actions\UpdateThemeRegionsAction;
use App\Domain\Content\Models\Menu;
use App\Domain\Shared\ValueObjects\Money;
use App\Models\User;
use App\Support\Theme\ThemeManager;
use App\Support\Theme\ThemeServiceProvider;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CheckoutSeeder::class]);
    resolve(ThemeManager::class)->activate('kehribar');
    ThemeServiceProvider::apply();
});

afterEach(fn () => resolve(ThemeManager::class)->activate(null));

it('builds a complete storefront with only the v2 theme system', function (): void {
    // Ana sayfa: temanın kendi bloğu (hero-split) + çekirdek bloklar, theme.php süzgeci
    $this->get('/')->assertOk()->assertSee('data-block="hero-split"', false)->assertSee('Doğanın ışığı')
        ->assertSee('data-block="newsletter"', false)->assertSee('tema-kehribar', false);

    // Kanca: ürün fiyatının altına taksit ipucu (tema ayarından)
    $p = makeProduct(['name' => 'Kehribar Teması Ürünü'], ['price' => Money::parse('100,00'), 'stock' => 1]);
    resolve(PublishProductAction::class)->handle($p);
    $this->get('/urun/'.$p->slug)->assertOk()->assertSee('6 taksit seçenekleri');

    // Temanın bölgesi + menü konumu + sayfa şablonu + kısa kod
    resolve(UpdateThemeRegionsAction::class)->handle('kehribar', 'announcement_bar', [['type' => 'rich-text', 'settings' => ['text' => 'Kandil haftası indirimi']]], User::factory()->admin()->create());
    $page = resolve(SaveContentAction::class)->page(null, ['title' => 'Kandil', 'template' => 'landing', 'is_published' => true, 'body' => '<p>[vurgu]Özel[/vurgu] koleksiyon</p>']);

    $this->get($page->url())->assertOk()->assertSee('Kandil haftası indirimi')
        ->assertSee('<mark class="rounded bg-accent-soft px-1 text-foreground">Özel</mark>', false);

    expect(Menu::locations())->toHaveKey('social')
        ->and(resolve(ThemeManager::class)->templates('page'))->toHaveKey('landing');
    $this->artisan('theme:validate', ['slug' => 'kehribar'])->assertSuccessful();
});
