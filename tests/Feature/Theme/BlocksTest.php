<?php

declare(strict_types=1);

use App\Domain\Content\Actions\UpdateThemeRegionsAction;
use App\Domain\Customer\Models\Customer;
use App\Filament\Clusters\Settings\Pages\ManageRegions;
use App\Models\User;
use App\Settings\ThemeSettings;
use App\Support\Blocks\BlockRegistry;
use App\Support\Theme\ThemeManager;
use App\Support\Theme\ThemeServiceProvider;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CheckoutSeeder::class]);
    $this->admin = User::factory()->admin()->create();
});

function saveRegion(string $region, array $blocks, ?User $user = null): void
{
    resolve(UpdateThemeRegionsAction::class)->handle('sade', $region, $blocks, $user);
}

it('renders the home page from blocks, including v1 section blocks', function (): void {
    $this->get('/')->assertOk()->assertSee('data-block="hero"', false)->assertSee('El emeği tesbihler');

    saveRegion('home', [['type' => 'rich-text', 'settings' => ['title' => 'Bloktan merhaba', 'text' => 'x']]], $this->admin);
    $this->get('/')->assertOk()->assertSee('Bloktan merhaba')->assertDontSee('data-block="hero"', false);
    expect(resolve(ThemeSettings::class)->layouts['sade'][0]['type'])->toBe('rich-text'); // v1 düzeniyle eşit
});

it('sanitizes block settings and drops unknown or forbidden blocks', function (): void {
    saveRegion('header_top', [
        ['type' => 'banner', 'settings' => ['title' => '<script>x</script>Başlık', 'button_text' => 'Git', 'button_url' => 'javascript:alert(1)', 'align' => 'kotu', 'image' => '../../.env']],
        ['type' => 'yok-boyle-blok', 'settings' => []],
        ['type' => 'html', 'settings' => ['html' => '<p>ham</p>']],
        ['type' => 'hero', 'settings' => []], // yalnızca home bölgesinde
    ], $this->admin);

    $stored = resolve(ThemeSettings::class)->regions['sade']['header_top'];
    expect($stored)->toHaveCount(1)
        ->and($stored[0]['settings'])->toMatchArray(['title' => 'xBaşlık', 'button_url' => null, 'align' => 'left', 'image' => null]);

    $super = User::factory()->superAdmin()->create();
    saveRegion('footer_top', [['type' => 'html', 'settings' => ['html' => '<p onclick="x()">Özel <script>alert(1)</script></p>']]], $super);
    $this->get('/')->assertOk()->assertSee('<p>Özel </p>', false)->assertDontSee('onclick', false)->assertDontSee('alert(1)', false);
});

it('respects audience, schedule and device visibility', function (): void {
    saveRegion('header_top', [
        ['type' => 'rich-text', 'settings' => ['text' => 'Misafire özel'], 'visibility' => ['audience' => 'guest']],
        ['type' => 'rich-text', 'settings' => ['text' => 'Üyeye özel'], 'visibility' => ['audience' => 'customer']],
        ['type' => 'rich-text', 'settings' => ['text' => 'Geleceğin bloğu'], 'visibility' => ['starts_at' => now()->addDay()->toIso8601String()]],
        ['type' => 'rich-text', 'settings' => ['text' => 'Mobil blok'], 'visibility' => ['device' => 'mobile']],
    ], $this->admin);

    $this->get('/')->assertSee('Misafire özel')->assertDontSee('Üyeye özel')->assertDontSee('Geleceğin bloğu')
        ->assertSee('block block-rich-text md:hidden', false);

    $this->actingAs(Customer::factory()->create(), 'customer');
    $this->get('/')->assertSee('Üyeye özel')->assertDontSee('Misafire özel');
});

it('renders FAQ structured data and only privacy-friendly video embeds', function (): void {
    saveRegion('footer_top', [
        ['type' => 'faq', 'settings' => ['title' => 'SSS', 'items' => [['q' => 'Kargo kaç gün?', 'a' => '1-3 iş günü.']]]],
        ['type' => 'video', 'settings' => ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ']],
        ['type' => 'video', 'settings' => ['url' => 'https://kotu.example/video']],
    ], $this->admin);

    $html = $this->get('/')->assertOk()->getContent();
    expect($html)->toContain('"@type":"FAQPage"')->toContain('youtube-nocookie.com/embed/dQw4w9WgXcQ')
        ->and(substr_count($html, 'data-block="video"'))->toBe(2) // ikincisi boş çizilir (geçersiz kaynak)
        ->and($html)->not->toContain('kotu.example');
    expect((string) $this->get('/')->headers->get('Content-Security-Policy'))->toContain('https://www.youtube-nocookie.com');
});

it('lets a theme override a core block', function (): void {
    $dir = base_path('themes/test-blok');
    File::ensureDirectoryExists("{$dir}/blocks/banner");
    File::put("{$dir}/theme.json", json_encode(['name' => 'Test Blok', 'slug' => 'test-blok', 'version' => '1.0.0', 'parent' => 'sade', 'regions' => ['ozel' => 'Özel bölge']]));
    File::put("{$dir}/blocks/banner/block.json", json_encode(['name' => 'Tema bannerı', 'regions' => ['*'], 'settings' => ['title' => ['type' => 'text', 'label' => 'Başlık']]]));
    File::put("{$dir}/blocks/banner/view.blade.php", '<p id="tema-banner">{{ $settings[\'title\'] }}</p>');

    try {
        resolve(ThemeManager::class)->repository()->flush();
        resolve(ThemeManager::class)->activate('test-blok');
        ThemeServiceProvider::apply();
        resolve(BlockRegistry::class)->flush();

        expect(resolve(BlockRegistry::class)->get('banner')?->name)->toBe('Tema bannerı')
            ->and(resolve(ThemeManager::class)->regions())->toHaveKey('ozel');
        resolve(UpdateThemeRegionsAction::class)->handle('test-blok', 'header_top', [['type' => 'banner', 'settings' => ['title' => 'Tema']]], $this->admin);
        $this->get('/')->assertOk()->assertSee('id="tema-banner"', false);
    } finally {
        File::deleteDirectory($dir);
        resolve(ThemeManager::class)->activate(null);
        resolve(ThemeManager::class)->repository()->flush();
    }
});

it('edits regions from the panel', function (): void {
    $this->actingAs($this->admin);
    $this->get('/yonetim/ayarlar/bolgeler')->assertOk()->assertSee('Bölgeler ve bloklar');

    Livewire::test(ManageRegions::class)
        ->set('data.region', 'footer_top')
        ->set('data.blocks', ['a' => ['type' => 'spacer', 'data' => ['size' => 'lg', '_visibility' => ['device' => 'all', 'audience' => 'all']]]])
        ->call('save')->assertHasNoErrors();

    expect(resolve(ThemeSettings::class)->regions['sade']['footer_top'][0])->toMatchArray(['type' => 'spacer', 'settings' => ['size' => 'lg']]);
    $this->actingAs(User::factory()->editor()->create())->get('/yonetim/ayarlar/bolgeler')->assertForbidden();
});
