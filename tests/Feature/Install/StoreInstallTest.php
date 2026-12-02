<?php

declare(strict_types=1);

use App\Models\User;
use App\Settings\GeneralSettings;
use App\Settings\InstallSettings;
use App\Settings\ThemeSettings;
use App\Support\Auth\Roles;
use App\Support\Install\EnvWriter;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->env = tempnam(sys_get_temp_dir(), 'env');
    copy(base_path('.env.example'), $this->env);
});

afterEach(function (): void {
    File::delete($this->env);
    File::deleteDirectory(base_path('sites/deneme-magaza'));
});

function installArgs(array $overrides = []): array
{
    return [
        '--code' => 'deneme-magaza', '--name' => 'Deneme Mağaza', '--url' => 'https://deneme.example.com', '--theme' => 'zarif',
        '--order-prefix' => 'DNM', '--admin-path' => 'panel-x7k2', '--admin-name' => 'Kurucu', '--admin-email' => 'kurucu@example.com',
        '--no-interaction' => true, ...$overrides,
    ];
}

it('writes env values safely and keeps the rest of the file', function (): void {
    file_put_contents($this->env, "# yorum\nAPP_NAME=Eski\nDB_HOST=127.0.0.1\n");
    EnvWriter::write($this->env, ['APP_NAME' => 'Tesbih Mağazası', 'STORE_CODE' => 'tesbih', 'MAIL_FROM_NAME' => 'A "B" $C']);

    $content = file_get_contents($this->env);
    expect($content)->toContain("# yorum\n")->toContain('APP_NAME="Tesbih Mağazası"')->toContain("DB_HOST=127.0.0.1\n")
        ->toContain("STORE_CODE=tesbih\n")->toContain('MAIL_FROM_NAME="A \"B\" \$C"')
        ->and(substr_count($content, 'APP_NAME='))->toBe(1)
        ->and(EnvWriter::read($this->env, 'STORE_CODE'))->toBe('tesbih')
        ->and(decoct(fileperms($this->env) & 0777))->toBe('600');

    expect(fn () => EnvWriter::write($this->env, ['APP_NAME' => "kötü\nDB_PASSWORD=x"]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => EnvWriter::write($this->env, ['app name' => 'x']))->toThrow(InvalidArgumentException::class);
});

it('installs a new site non-interactively without taking passwords as options', function (): void {
    $this->artisan('store:install', installArgs(['--env-file' => $this->env]))
        ->expectsOutputToContain('Kurulum tamamlandı')
        ->expectsOutputToContain('tek kullanımlık bağlantı')
        ->assertSuccessful();

    expect(EnvWriter::read($this->env, 'STORE_CODE'))->toBe('deneme-magaza')
        ->and(EnvWriter::read($this->env, 'APP_URL'))->toBe('https://deneme.example.com')
        ->and(EnvWriter::read($this->env, 'ADMIN_PATH'))->toBe('panel-x7k2')
        ->and(EnvWriter::read($this->env, 'STORE_ORDER_PREFIX'))->toBe('DNM')
        ->and(EnvWriter::read($this->env, 'APP_KEY'))->toStartWith('base64:')
        ->and(file_get_contents($this->env))->not->toContain('kurucu@example.com'); // kişisel veri .env'e yazılmaz

    $admin = User::query()->where('email', 'kurucu@example.com')->sole();
    expect($admin->hasRole(Roles::SuperAdmin->value))->toBeTrue()
        ->and(resolve(GeneralSettings::class)->store_name)->toBe('Deneme Mağaza')
        ->and(resolve(ThemeSettings::class)->active)->toBe('zarif')
        ->and(resolve(InstallSettings::class)->core_version)->toBe(config('store.core_version'))
        ->and(is_file(base_path('sites/deneme-magaza/bootstrap.php')))->toBeTrue()
        ->and(is_file(base_path('sites/deneme-magaza/lang/tr.json')))->toBeTrue();

    // Kurulu sitede --force olmadan tekrar çalışmaz; --force ile adımlar tekrar çalıştırılabilir (idempotent).
    $this->artisan('store:install', installArgs(['--env-file' => $this->env]))->assertFailed();
    $this->artisan('store:install', installArgs(['--env-file' => $this->env, '--force' => true]))->expectsOutputToContain('Yönetici zaten vardı')->assertSuccessful();
    expect(User::query()->where('email', 'kurucu@example.com')->count())->toBe(1);
});

it('validates install input', function (array $override): void {
    $this->artisan('store:install', installArgs(['--env-file' => $this->env, ...$override]))->assertFailed();
    expect(User::query()->where('email', 'kurucu@example.com')->exists())->toBeFalse();
})->with([
    'bad code' => [['--code' => 'Kötü Kod!']],
    'unknown theme' => [['--theme' => 'yok-boyle']],
    'bad prefix' => [['--order-prefix' => 'uzun-onek']],
    'reserved admin path' => [['--admin-path' => 'giris']],
]);

it('checks the site and treats launch blockers as errors in production', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    User::factory()->superAdmin()->create();

    $this->artisan('store:doctor')->expectsOutputToContain('Süper Admin')->assertSuccessful();

    $json = $this->artisan('store:doctor', ['--json' => true]);
    $json->assertSuccessful();

    $this->app['env'] = 'production';
    config(['app.debug' => true, 'app.url' => 'http://insecure.test']);
    $this->artisan('store:doctor')->assertFailed();
    $this->app['env'] = 'testing';
});

it('records the core version on update', function (): void {
    $this->artisan('store:update', ['--no-optimize' => true])->assertSuccessful();

    expect(resolve(InstallSettings::class)->core_version)->toBe(config('store.core_version'));
});

it('isolates cache, redis, session and horizon keys per site code', function (): void {
    $slug = Str::slug((string) env('STORE_CODE', 'default'));

    expect(config('cache.prefix'))->toStartWith($slug.'-')
        ->and(config('database.redis.options.prefix'))->toStartWith($slug.'-')
        ->and(config('session.cookie'))->toBe($slug.'-session')
        ->and(config('horizon.prefix'))->toStartWith(Str::slug((string) env('STORE_CODE', 'default'), '_'));
});
