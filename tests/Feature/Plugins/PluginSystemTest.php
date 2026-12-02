<?php

declare(strict_types=1);

use App\Domain\Plugin\Actions\ActivatePluginAction;
use App\Domain\Plugin\Actions\DeactivatePluginAction;
use App\Domain\Plugin\Actions\UninstallPluginAction;
use App\Domain\Plugin\Actions\UpdatePluginSettingsAction;
use App\Filament\Clusters\Settings\Pages\ManagePlugins;
use App\Models\User;
use App\Settings\PluginSettings;
use App\Support\Hooks\Hooks;
use App\Support\Plugins\PluginManager;
use App\Support\Plugins\PluginPackages;
use App\Support\Plugins\PluginRepository;
use Database\Seeders\CheckoutSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CheckoutSeeder::class]);
    $this->root = sys_get_temp_dir().'/eklentiler-'.bin2hex(random_bytes(4));
    $this->repo = sys_get_temp_dir().'/eklenti-depo-'.bin2hex(random_bytes(4));
    File::ensureDirectoryExists($this->repo);
    config(['store.plugins_installed_path' => $this->root, 'store.plugins_path' => $this->repo]);
    app()->forgetInstance(PluginRepository::class);
    app()->forgetInstance(PluginManager::class);
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
    File::deleteDirectory($this->repo);
    app()->forgetInstance(PluginRepository::class);
    app()->forgetInstance(PluginManager::class);
});

/**
 * Geçici eklenti: benzersiz kod (ad alanı süreç boyunca benzersiz olmalı).
 *
 * @param  array<string, mixed>  $manifest
 * @param  array<string, string>  $files
 */
function fixturePlugin(string $root, string $boot = '', array $manifest = [], array $files = [], ?string $slug = null): string
{
    $slug ??= 'fx'.bin2hex(random_bytes(4));
    $studly = Str::studly($slug);
    $dir = "{$root}/{$slug}";
    File::ensureDirectoryExists("{$dir}/src");
    File::put("{$dir}/plugin.json", json_encode(['name' => 'Fikstür '.$slug, 'slug' => $slug, 'version' => '1.0.0', ...$manifest]));
    File::put("{$dir}/src/Plugin.php", "<?php\nnamespace Plugins\\{$studly};\nfinal class Plugin extends \\App\\Support\\Plugins\\AbstractPlugin\n{\n    protected function bootPlugin(): void\n    {\n        {$boot}\n    }\n}\n");
    foreach ($files as $name => $content) {
        File::ensureDirectoryExists(dirname("{$dir}/{$name}"));
        File::put("{$dir}/{$name}", $content);
    }
    resolve(PluginRepository::class)->flush();

    return $slug;
}

it('discovers plugins and lists invalid manifests without breaking', function (): void {
    $ok = fixturePlugin($this->root);
    File::ensureDirectoryExists($this->root.'/kotu');
    File::put($this->root.'/kotu/plugin.json', json_encode(['name' => 'Kötü', 'slug' => 'kotu', 'version' => '1.0.0', 'provider' => User::class]));

    $repo = resolve(PluginRepository::class);
    expect($repo->all())->toHaveKey($ok)->not->toHaveKey('kotu')
        ->and($repo->invalid()['kotu'])->toContain('Plugins\\Kotu\\');

    $this->artisan('plugin:list')->expectsOutputToContain($ok)->assertSuccessful();
    $this->artisan('plugin:validate')->assertFailed();
});

it('activates, renders hooks, creates permissions and deactivates without losing data', function (): void {
    $slug = fixturePlugin($this->root, '$this->action("footer.before", fn () => "<eklenti-selam>"); $this->filter("body.classes", fn (array $c): array => [...$c, "eklenti-govde"]);', ['permissions' => ['yonet' => 'Yönet'], 'settings' => ['not' => ['type' => 'text', 'label' => 'Not']]]);
    $admin = User::factory()->superAdmin()->create();

    resolve(ActivatePluginAction::class)->handle($slug, $admin);
    resolve(UpdatePluginSettingsAction::class)->handle($slug, ['not' => 'kalsın'], $admin);

    $this->get('/')->assertOk()->assertSee('&lt;eklenti-selam&gt;', false)->assertSee('eklenti-govde', false); // düz metin kaçışlanır
    expect(Permission::query()->where('name', "plugin.{$slug}.yonet")->exists())->toBeTrue()
        ->and(resolve(PluginManager::class)->status(resolve(PluginRepository::class)->find($slug)))->toBe('active');

    resolve(DeactivatePluginAction::class)->handle($slug, $admin);
    $this->get('/')->assertOk()->assertDontSee('eklenti-selam', false);
    expect(resolve(PluginSettings::class)->values[$slug]['not'])->toBe('kalsın');

    $this->artisan('plugin:uninstall', ['slug' => $slug, '--force' => true])->assertSuccessful();
    expect(resolve(PluginSettings::class)->values)->not->toHaveKey($slug)
        ->and(Permission::query()->where('name', "plugin.{$slug}.yonet")->exists())->toBeFalse();
});

it('loads active plugins on the next request and skips everything in safe mode', function (): void {
    $slug = fixturePlugin($this->root, '$this->filter("body.classes", fn (array $c): array => [...$c, "yeni-istek"]);');
    $settings = resolve(PluginSettings::class);
    $settings->active = [$slug];
    $settings->save();

    $manager = resolve(PluginManager::class);
    $manager->loadActive(app());
    $this->get('/')->assertSee('yeni-istek', false);

    config(['store.plugins_safe_mode' => true]);
    expect(fn () => resolve(ActivatePluginAction::class)->handle($slug))->toThrow(InvalidArgumentException::class, 'Güvenli mod');
    app()->forgetInstance(PluginManager::class);
    resolve(Hooks::class)->forgetSource('plugin:'.$slug);
    resolve(PluginManager::class)->loadActive(app());
    $this->get('/')->assertDontSee('yeni-istek', false);
});

it('stores secrets encrypted and sanitizes settings against the schema', function (): void {
    $slug = fixturePlugin($this->root, manifest: ['settings' => [
        'anahtar' => ['type' => 'secret', 'label' => 'Anahtar'],
        'adres' => ['type' => 'url', 'label' => 'Adres'],
        'renk' => ['type' => 'select', 'label' => 'Renk', 'options' => ['a' => 'A', 'b' => 'B'], 'default' => 'a'],
    ]]);

    $action = resolve(UpdatePluginSettingsAction::class);
    $action->handle($slug, ['anahtar' => 'gizli-123', 'adres' => 'javascript:alert(1)', 'renk' => 'z', 'fazla' => 'x']);
    $stored = resolve(PluginSettings::class)->values[$slug];

    expect($stored)->not->toHaveKey('fazla')
        ->and($stored['anahtar'])->not->toContain('gizli-123')
        ->and(plugin_setting("{$slug}.anahtar"))->toBe('gizli-123')
        ->and(plugin_setting("{$slug}.adres"))->toBeNull()
        ->and(plugin_setting("{$slug}.renk"))->toBe('a');

    $action->handle($slug, ['anahtar' => '', 'renk' => 'b']); // boş gizli alan eskisini korur
    expect(plugin_setting("{$slug}.anahtar"))->toBe('gizli-123')->and(plugin_setting("{$slug}.renk"))->toBe('b');
});

it('enforces dependencies and core compatibility', function (): void {
    $base = fixturePlugin($this->root, manifest: ['version' => '1.2.0']);
    $addon = fixturePlugin($this->root, manifest: ['requires' => ['plugins' => [$base => '^1.0']]]);
    $tooNew = fixturePlugin($this->root, manifest: ['requires' => ['core' => '^9.0']]);
    $wrongVersion = fixturePlugin($this->root, manifest: ['requires' => ['plugins' => [$base => '^2.0']]]);

    expect(fn () => resolve(ActivatePluginAction::class)->handle($addon))->toThrow(InvalidArgumentException::class, "Önce {$base}")
        ->and(fn () => resolve(ActivatePluginAction::class)->handle($tooNew))->toThrow(InvalidArgumentException::class, 'çekirdek ^9.0')
        ->and(fn () => resolve(ActivatePluginAction::class)->handle($wrongVersion))->toThrow(InvalidArgumentException::class, '^2.0 olmalı');

    resolve(ActivatePluginAction::class)->handle($base);
    resolve(ActivatePluginAction::class)->handle($addon);
    expect(fn () => resolve(DeactivatePluginAction::class)->handle($base))->toThrow(InvalidArgumentException::class, $addon);
});

it('disables a plugin that fails to boot, notifies admins and keeps hook errors on the page', function (): void {
    $admin = User::factory()->admin()->create();
    $broken = fixturePlugin($this->root, 'throw new \RuntimeException("bozuk eklenti");');

    expect(fn () => resolve(ActivatePluginAction::class)->handle($broken))->toThrow(InvalidArgumentException::class, 'bozuk eklenti');
    expect(resolve(PluginManager::class)->isActive($broken))->toBeFalse()
        ->and(resolve(PluginManager::class)->failure($broken)['message'])->toContain('RuntimeException: bozuk eklenti')
        ->and($admin->fresh()->notifications()->count())->toBe(1);

    $noisy = fixturePlugin($this->root, '$this->action("footer.before", fn () => throw new \RuntimeException("kanca hatası"));');
    resolve(ActivatePluginAction::class)->handle($noisy);
    $this->get('/')->assertOk(); // yalnızca o dinleyici atlanır
});

it('runs plugin migrations on activate and drops them on uninstall', function (): void {
    config(['database.connections.plugin_ddl' => config('database.connections.mysql'), 'store.plugins_migration_connection' => 'plugin_ddl']);
    $slug = 'fx'.bin2hex(random_bytes(4));
    $table = "plg_{$slug}_items";
    fixturePlugin($this->root, manifest: ['permissions' => ['gor' => 'Gör'], 'settings' => ['x' => ['type' => 'text']]], files: [
        'database/migrations/2026_12_01_000001_create_items.php' => "<?php\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Support\\Facades\\Schema;\nreturn new class extends Migration {\n public function up(): void { Schema::create('{$table}', fn (\$t) => \$t->id()); }\n public function down(): void { Schema::dropIfExists('{$table}'); }\n};\n",
    ], slug: $slug);

    try {
        resolve(ActivatePluginAction::class)->handle($slug);
        resolve(UpdatePluginSettingsAction::class)->handle($slug, ['x' => 'y']);
        expect(Schema::connection('plugin_ddl')->hasTable($table))->toBeTrue();

        expect(fn () => resolve(UninstallPluginAction::class)->handle($slug))->toThrow(InvalidArgumentException::class, 'devre dışı');
        resolve(DeactivatePluginAction::class)->handle($slug);
        resolve(UninstallPluginAction::class)->handle($slug, deleteFiles: true);

        expect(Schema::connection('plugin_ddl')->hasTable($table))->toBeFalse()
            ->and(Permission::query()->where('name', 'like', "plugin.{$slug}.%")->exists())->toBeFalse()
            ->and(resolve(PluginSettings::class)->values)->not->toHaveKey($slug)
            ->and(is_dir($this->root.'/'.$slug))->toBeFalse();
    } finally {
        Schema::connection('plugin_ddl')->dropIfExists($table);
        DB::connection('plugin_ddl')->table('migrations')->where('migration', '2026_12_01_000001_create_items')->delete();
    }
});

it('rejects migrations that touch core tables or run raw sql', function (): void {
    $slug = fixturePlugin($this->root, files: [
        'database/migrations/2026_12_01_000001_x.php' => "<?php\nreturn new class extends Illuminate\\Database\\Migrations\\Migration { public function up(): void { Schema::table('users', fn (\$t) => \$t->string('x')); DB::statement('DROP TABLE orders'); } };\n",
    ]);

    expect(fn () => resolve(ActivatePluginAction::class)->handle($slug))->toThrow(InvalidArgumentException::class, "Schema::table('users')");
    $this->artisan('plugin:validate', ['slug' => $slug])->expectsOutputToContain('ham SQL')->assertFailed();
});

it('installs zip packages behind the same safety checks as themes', function (): void {
    $zip = function (array $files): string {
        $path = tempnam(sys_get_temp_dir(), 'pz').'.zip';
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $z->addFromString($name, $content);
        }
        $z->close();

        return $path;
    };
    $packages = resolve(PluginPackages::class);
    $manifest = fn (string $slug): string => (string) json_encode(['name' => 'Paket', 'slug' => $slug, 'version' => '1.0.0']);

    $plugin = $packages->install($zip(['paketli/plugin.json' => $manifest('paketli'), 'paketli/src/Plugin.php' => "<?php\nnamespace Plugins\\Paketli;\nfinal class Plugin extends \\App\\Support\\Plugins\\AbstractPlugin {}\n"]));
    expect($plugin->installed)->toBeTrue()->and(is_file($this->root.'/paketli/src/Plugin.php'))->toBeTrue();
    expect(fn () => $packages->install($zip(['plugin.json' => $manifest('paketli')])))->toThrow(InvalidArgumentException::class, 'zaten kurulu');

    File::ensureDirectoryExists($this->repo.'/depoda');
    expect(fn () => $packages->install($zip(['plugin.json' => $manifest('depoda')])))->toThrow(InvalidArgumentException::class, 'depo içi');
    expect(fn () => $packages->install($zip(['plugin.json' => $manifest('arsiv'), 'x.phar' => 'x'])))->toThrow(InvalidArgumentException::class, 'İzin verilmeyen dosya türü')
        ->and(fn () => $packages->install($zip(['plugin.json' => $manifest('svgli'), 'a.svg' => '<svg/>'])))->toThrow(InvalidArgumentException::class, 'İzin verilmeyen dosya türü')
        ->and(fn () => $packages->install($zip(['../plugin.json' => $manifest('kacak')])))->toThrow(InvalidArgumentException::class, 'Güvensiz dosya yolu')
        ->and(fn () => $packages->install($zip(['plugin.json' => $manifest('saglayicisiz')])))->toThrow(InvalidArgumentException::class, 'Sağlayıcı dosyası yok');
});

it('scaffolds a plugin that validates and enables from the command line', function (): void {
    $this->artisan('make:plugin', ['slug' => 'iskelet-'.bin2hex(random_bytes(2)), '--name' => 'İskelet', '--migration' => true])->assertSuccessful();
    $slug = basename(glob($this->repo.'/iskelet-*')[0] ?? '');
    resolve(PluginRepository::class)->flush();

    $this->artisan('plugin:validate', ['slug' => $slug])->assertSuccessful();
    expect(File::get($this->repo."/{$slug}/plugin.json"))->toContain('"core": "^1.0.0"')
        ->and(glob($this->repo."/{$slug}/database/migrations/*_create_plg_".str_replace('-', '_', $slug).'_items_table.php'))->toHaveCount(1);
});

it('keeps plugin lifecycle to super admins and upload behind the flag', function (): void {
    $slug = fixturePlugin($this->root, manifest: ['settings' => ['not' => ['type' => 'text', 'label' => 'Not']]]);

    $this->actingAs(User::factory()->admin()->create());
    $this->get('/yonetim/ayarlar/eklentiler')->assertOk()->assertSee('Fikstür '.$slug)->assertSee('PLUGINS_ALLOW_UPLOAD');
    Livewire::test(ManagePlugins::class)->assertActionHidden('upload')
        ->assertActionHidden(TestAction::make('activate')->arguments(['plugin' => $slug]))
        ->callAction(TestAction::make('settings')->arguments(['plugin' => $slug]), ['not' => 'paneldeki not'])
        ->assertHasNoActionErrors();
    expect(plugin_setting("{$slug}.not"))->toBe('paneldeki not');

    config(['store.plugins_allow_upload' => true]);
    $this->actingAs(User::factory()->superAdmin()->create());
    Livewire::test(ManagePlugins::class)->assertActionVisible('upload')
        ->callAction(TestAction::make('activate')->arguments(['plugin' => $slug]))
        ->assertNotified("Fikstür {$slug} etkinleştirildi");
    expect(resolve(PluginManager::class)->isActive($slug))->toBeTrue();
});
