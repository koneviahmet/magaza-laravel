<?php

declare(strict_types=1);

use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Actions\UpdateThemeSettingsAction;
use App\Filament\Clusters\Settings\Pages\ManageTheme;
use App\Models\User;
use App\Settings\GeneralSettings;
use App\Support\Theme\ThemeManager;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(DemoCatalogSeeder::class);
});

it('renders the home page sections from the active theme', function (): void {
    $this->get('/')->assertOk()
        ->assertSee('El emeği tesbihler')
        ->assertSee('Öne çıkanlar')
        ->assertSee('Sıkma Kehribar Tesbih 33&#039;lük', false)
        ->assertSee('--color-primary', false);
});

it('switches to the Zarif theme with its own components and fallbacks', function (): void {
    resolve(UpdateThemeSettingsAction::class)->handle('zarif', [], null, activate: true);

    $this->get('/')->assertOk()
        ->assertSee('Zamansız bir zarafet')   // zarif varsayılan düzeni + hero
        ->assertSee('aspect-[4/5]', false)    // zarif ürün kartı
        ->assertSee('Seçkin parçalar')        // zarif çevirisi
        ->assertSee('Ürün ara');              // header Sade'den
});

it('lists a category including subcategories', function (): void {
    $this->get('/kategori/kehribar-tesbihler')->assertOk()
        ->assertSee('Damla Kehribar 33&#039;lük', false)
        ->assertSee('Sıkma Kehribar Tesbih', false)
        ->assertDontSee('Oltu Taşı 99');
});

it('filters by attribute and price', function (): void {
    $this->get('/kategori/tesbihler?f[material][]=oltu-tasi')->assertOk()
        ->assertSee('Oltu Taşı 99', false)->assertDontSee('Kuka Tesbih 33');

    $this->get('/ara?min=10000')->assertOk()
        ->assertSee('Damla Kehribar', false)->assertDontSee('Kuka Tesbih 33');
});

it('filters by variant axis values too', function (): void {
    $this->get('/ara?f[bead_size][]=10-mm')->assertOk()
        ->assertSee('Sıkma Kehribar', false)->assertDontSee('Kuka Tesbih 33');
});

it('searches products', function (): void {
    $this->get('/ara?q=oltu')->assertOk()->assertSee('Oltu Taşı 99', false)->assertDontSee('Kuka Tesbih 33');
    $this->get('/ara?q=TSB-DMK')->assertOk()->assertSee('Damla Kehribar', false);
});

it('ignores malicious filter input', function (): void {
    $this->get('/ara?f[x%27or%201=1][]=a&f[material][]=%3Cscript%3E&min=abc&sirala=DROP')->assertOk();
});

it('shows a product page with variants, specs and structured data', function (): void {
    $this->get('/urun/sikma-kehribar-tesbih-33luk')->assertOk()
        ->assertSee('Boncuk ölçüsü')
        ->assertSee('₺1.450,00', false)
        ->assertSee('"@type":"Product"', false)
        ->assertSee('Sıkma Kehribar');
});

it('hides draft products', function (): void {
    $draft = Product::query()->where('status', 'draft')->firstOrFail();

    $this->get('/urun/'.$draft->slug)->assertNotFound()->assertSee('Aradığınız sayfa bulunamadı');
});

it('marks pages noindex until indexing is allowed', function (): void {
    $this->get('/')->assertSee('noindex, nofollow', false);
});

it('shows the maintenance page to visitors but not to admins', function (): void {
    $general = resolve(GeneralSettings::class);
    $general->maintenance_mode = true;
    $general->save();

    $this->get('/')->assertStatus(503)->assertSee('bakım');
    $this->actingAs(User::factory()->admin()->create())->get('/')->assertOk();
});

it('lets admins manage the theme from the panel', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    $this->get('/yonetim/ayarlar/tema')->assertOk()->assertSee('Aktif tema');

    Livewire::test(ManageTheme::class)
        ->set('data.theme', 'zarif')
        ->set('data.values.colors.primary', '#334455')
        ->call('save')
        ->assertHasNoErrors();

    expect(resolve(ThemeManager::class)->active()->slug)->toBe('zarif');
    $this->get('/')->assertSee('--color-primary:#334455', false);
});
