<?php

declare(strict_types=1);

use App\Filament\Clusters\Settings\Pages\ManageThemes;
use App\Models\User;
use App\Settings\ThemeSettings;
use App\Support\Theme\ThemeManager;
use App\Support\Theme\ThemePackages;
use App\Support\Theme\ThemeRepository;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CheckoutSeeder::class]);
    $this->root = sys_get_temp_dir().'/temalar-'.bin2hex(random_bytes(4));
    config(['store.themes_path' => $this->root]);
    app()->forgetInstance(ThemeRepository::class);
    app()->forgetInstance(ThemeManager::class);
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
    app()->forgetInstance(ThemeRepository::class);
    app()->forgetInstance(ThemeManager::class);
});

/** @param array<string, string> $files */
function themeZip(array $files, ?string $symlink = null): string
{
    $path = tempnam(sys_get_temp_dir(), 'tz').'.zip';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }
    if ($symlink !== null) {
        $zip->addFromString($symlink, '/etc/passwd');
        $zip->setExternalAttributesName($symlink, ZipArchive::OPSYS_UNIX, 0120777 << 16);
    }
    $zip->close();

    return $path;
}

function manifest(array $extra = []): string
{
    return (string) json_encode(['name' => 'Paket Tema', 'slug' => 'paket-tema', 'version' => '1.2.0', 'parent' => 'sade', 'assets' => ['dist' => 'dist/theme.css'], ...$extra]);
}

it('installs a valid package and serves its compiled css', function (): void {
    $zip = themeZip([
        'paket-tema/theme.json' => manifest(['requires' => ['core' => '^1.0']]),
        'paket-tema/dist/theme.css' => ':root{--paket:1}',
        'paket-tema/views/partials/announcement.blade.php' => '<div id="paket-duyuru">Paket</div>',
        'paket-tema/theme.php' => "<?php\nreturn function (App\\Support\\Theme\\ThemeContext \$t): void { \$t->filter('body.classes', fn (array \$c): array => [...\$c, 'paket']); };",
    ]);

    $theme = resolve(ThemePackages::class)->install($zip);
    expect($theme->installed)->toBeTrue()->and($theme->path)->toStartWith($this->root);

    resolve(ThemeManager::class)->activate('paket-tema');
    $html = $this->get('/')->assertOk()->assertSee('id="paket-duyuru"', false)->getContent();
    preg_match('#href="([^"]+/tema-varlik/paket-tema/dist/theme\.css\?v=[a-f0-9]+)"#', $html, $m);
    expect($m)->not->toBeEmpty();
    $this->get($m[1])->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
    $this->get('/tema-varlik/paket-tema/theme.json')->assertNotFound();
    $this->get('/tema-varlik/paket-tema/..%2F..%2F.env')->assertNotFound();
    $this->get('/tema-varlik/sade/assets/css/theme.css')->assertNotFound(); // çekirdek tema bu uçtan sunulmaz
});

it('rejects hostile or incompatible packages', function (array $files, string $message, ?string $symlink = null): void {
    expect(fn () => resolve(ThemePackages::class)->install(themeZip($files, $symlink)))->toThrow(InvalidArgumentException::class, $message);
    expect(is_dir($this->root.'/paket-tema'))->toBeFalse();
})->with([
    'yol geçişi' => [['../kotu.txt' => 'x', 'theme.json' => '{}'], 'Güvensiz dosya yolu'],
    'svg' => [['theme.json' => '{}', 'a.svg' => '<svg/>'], 'İzin verilmeyen dosya türü'],
    'php' => [['theme.json' => '{}', 'shell.php' => '<?php'], 'İzin verilmeyen dosya türü'],
    'gizli dosya' => [['theme.json' => '{}', '.htaccess' => 'x'], 'Güvensiz dosya yolu'],
    'çekirdek kod' => [['theme.json' => '{"name":"S","slug":"sade","version":"1.0.0"}'], 'çekirdek bir temanın kodu'],
    'sürüm' => [['theme.json' => '{"name":"P","slug":"paket-tema","version":"1.0.0","parent":"sade","requires":{"core":"^9.0"}}'], 'çekirdek ^9.0 istiyor'],
    'theme.json yok' => [['views/a.blade.php' => 'x'], 'theme.json olmalı'],
    'sembolik bağlantı' => [['theme.json' => '{}'], 'Sembolik bağlantı', 'link'],
]);

it('fixes the forbidden code case manifest', function (): void {
    $zip = themeZip(['theme.json' => manifest(), 'dist/theme.css' => 'x', 'views/x.blade.php' => '@php(DB::table("users")->delete())']);
    expect(fn () => resolve(ThemePackages::class)->install($zip))->toThrow(InvalidArgumentException::class, 'yasak statik çağrı DB::');
});

it('creates, exports, imports and deletes a child theme', function (): void {
    $packages = resolve(ThemePackages::class);
    $child = $packages->createChild('zarif', 'Benim Temam', 'benim-temam');
    expect($child->parent)->toBe('zarif')->and(is_file($this->root.'/benim-temam/theme.json'))->toBeTrue();

    $packages->importSettings('benim-temam', ['values' => ['colors.primary' => '#112233', 'colors.yok' => 'x'], 'regions' => ['footer_top' => [['type' => 'spacer', 'settings' => ['size' => 'sm']]]]]);
    expect($packages->exportSettings('benim-temam'))->toMatchArray(['theme' => 'benim-temam'])
        ->and(resolve(ThemeSettings::class)->values['benim-temam'])->toBe(['colors.primary' => '#112233'])
        ->and(resolve(ThemeSettings::class)->regions['benim-temam']['footer_top'][0]['type'])->toBe('spacer');

    expect(fn () => $packages->delete('zarif'))->toThrow(InvalidArgumentException::class, 'Çekirdek temalar silinemez');
    $packages->delete('benim-temam');
    expect(is_dir($this->root.'/benim-temam'))->toBeFalse();
});

it('shows the gallery and keeps zip upload behind the flag and super admin', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $this->get('/yonetim/ayarlar/temalar')->assertOk()->assertSee('Zarif')->assertSee('THEMES_ALLOW_UPLOAD');
    Livewire::test(ManageThemes::class)->assertActionHidden('upload');

    config(['store.themes_allow_upload' => true]);
    Livewire::test(ManageThemes::class)->assertActionHidden('upload'); // yönetici ≠ Süper Admin

    $this->actingAs(User::factory()->superAdmin()->create());
    Livewire::test(ManageThemes::class)->assertActionVisible('upload');
});
