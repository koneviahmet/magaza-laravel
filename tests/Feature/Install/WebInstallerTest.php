<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Auth\Roles;
use App\Support\Install\InstallContext;
use App\Support\Install\Installer;
use App\Support\Install\InstallState;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    $this->realEnvHash = is_file(base_path('.env')) ? md5_file(base_path('.env')) : null;
    $this->env = tempnam(sys_get_temp_dir(), 'env');
    copy(base_path('.env.example'), $this->env);
    config(['store.install_env_file' => $this->env]);
    $this->seed(RolesAndPermissionsSeeder::class);
});

afterEach(function (): void {
    // Kurulum testleri projenin gerçek .env'ine asla yazmamalı.
    expect(is_file(base_path('.env')) ? md5_file(base_path('.env')) : null)->toBe($this->realEnvHash);
    File::delete($this->env);
    File::deleteDirectory(base_path('sites/web-kurulum'));
});

function authorizeInstaller($test): void
{
    $token = InstallState::issueToken();
    $test->post('/kurulum/belirtec', ['token' => $token])->assertRedirect('/kurulum/gereksinimler');
}

it('is invisible without a token and after installation', function (): void {
    $this->get('/kurulum')->assertNotFound();
    $this->get('/kurulum/api/status')->assertNotFound();

    InstallState::issueToken();
    $this->get('/kurulum')->assertOk()->assertSee('store:install-token');
    $this->get('/kurulum/tema')->assertRedirect('/kurulum'); // doğrulanmamış oturum

    InstallState::lock();
    $this->get('/kurulum')->assertNotFound();
    $this->get('/kurulum/tamamlandi')->assertNotFound(); // kurulumu yapan oturum değil
});

it('rejects wrong tokens with a rate limit and enforces step order', function (): void {
    InstallState::issueToken();
    foreach (range(1, 5) as $i) {
        $this->post('/kurulum/belirtec', ['token' => 'yanlis'])->assertSessionHasErrors('token');
    }
    $this->post('/kurulum/belirtec', ['token' => 'yanlis'])->assertSessionHasErrors('token');
    expect(session('errors')->first('token'))->toStartWith('Çok fazla deneme.');

    $this->flushSession();
    RateLimiter::clear('installer-token:127.0.0.1');
    authorizeInstaller($this);
    $this->get('/kurulum/tema')->assertRedirect('/kurulum/gereksinimler');
});

it('installs a store end to end through the web wizard', function (): void {
    authorizeInstaller($this);
    $db = config('database.connections.mysql');

    $this->get('/kurulum/gereksinimler')->assertOk()->assertSee('PHP sürümü');
    $this->post('/kurulum/gereksinimler')->assertRedirect('/kurulum/veritabani');

    $this->post('/kurulum/veritabani', ['db' => ['host' => '127.0.0.1', 'port' => 3306, 'database' => 'yok;drop', 'username' => 'x']])->assertSessionHasErrors('db.database');
    $this->post('/kurulum/veritabani', ['db' => ['host' => $db['host'], 'port' => $db['port'], 'database' => $db['database'], 'username' => $db['username'], 'password' => $db['password']]])
        ->assertSessionHasErrors('db.database'); // dolu veritabanı onaysız
    $this->post('/kurulum/veritabani', ['db' => ['host' => $db['host'], 'port' => $db['port'], 'database' => $db['database'], 'username' => $db['username'], 'password' => $db['password'], 'allow_nonempty' => 1]])
        ->assertRedirect('/kurulum/magaza');
    expect(file_get_contents($this->env))->toContain('DB_DATABASE='.$db['database'])->toContain('SESSION_DRIVER=file')->toContain('QUEUE_CONNECTION=database');

    $this->post('/kurulum/magaza', ['site' => ['name' => 'Web Kurulum', 'code' => 'web-kurulum', 'url' => 'http://localhost', 'currency' => 'TRY', 'locales' => 'tr', 'prefix' => 'WEB']])->assertRedirect('/kurulum/tema');
    $this->get('/kurulum/tema')->assertOk()->assertSee('Zarif');
    $this->post('/kurulum/tema', ['theme' => 'zarif'])->assertRedirect('/kurulum/yonetici');
    $this->post('/kurulum/yonetici', ['admin' => ['name' => 'Kurucu', 'email' => 'Kurucu@Example.com', 'password' => 'kisa', 'password_confirmation' => 'kisa', 'path' => 'panel-abc']])->assertSessionHasErrors('admin.password');
    $this->post('/kurulum/yonetici', ['admin' => ['name' => 'Kurucu', 'email' => 'Kurucu@Example.com', 'password' => 'GucluParola2026', 'password_confirmation' => 'GucluParola2026', 'path' => 'panel-abc']])->assertRedirect('/kurulum/secenekler');
    expect(json_encode(session()->all()))->not->toContain('GucluParola2026'); // parola oturumda düz metin değil

    $this->post('/kurulum/secenekler', ['options' => ['demo' => 0]])->assertRedirect('/kurulum/kurulum');
    $this->get('/kurulum/kurulum')->assertOk()->assertSee('Kurulumu başlat');

    foreach (['env', 'migrate', 'seed', 'settings', 'site', 'storage', 'admin', 'finish'] as $key) {
        $this->postJson("/kurulum/calistir/{$key}")->assertOk()->assertJson(['status' => 'done']);
    }

    expect(User::query()->where('email', 'kurucu@example.com')->first()?->hasRole(Roles::SuperAdmin->value))->toBeTrue()
        ->and(file_get_contents($this->env))->toContain('STORE_CODE=web-kurulum')->toContain('ADMIN_PATH=panel-abc')
        ->and(InstallState::isInstalled())->toBeTrue();

    $this->get('/kurulum/tamamlandi')->assertOk()->assertSee('/panel-abc');
    $this->get('/kurulum/install.json')->assertOk()->assertJsonPath('admin.password_env', 'INSTALL_ADMIN_PASSWORD')->assertDontSee('GucluParola2026');
    $this->get('/kurulum/veritabani')->assertNotFound(); // kurulu sitede sihirbaz kapalı
});

it('installs through the bearer API without a database section', function (): void {
    $token = InstallState::issueToken();

    $this->getJson('/kurulum/api/status')->assertUnauthorized();
    $this->withToken('yanlis')->getJson('/kurulum/api/status')->assertUnauthorized();
    $this->withToken($token)->getJson('/kurulum/api/status')->assertOk()->assertJsonPath('installed', false)->assertJsonStructure(['requirements_ok', 'requirements']);

    $body = ['site' => ['name' => 'API Mağaza', 'code' => 'web-kurulum', 'url' => 'http://localhost', 'prefix' => 'API'], 'theme' => 'sade',
        'admin' => ['name' => 'Ajan', 'email' => 'ajan@example.com', 'path' => 'api-panel']];
    $this->withToken($token)->postJson('/kurulum/api/check', ['site' => ['code' => 'X']])->assertStatus(422)->assertJsonPath('ok', false);
    $this->withToken($token)->postJson('/kurulum/api/check', $body)->assertOk();

    $response = $this->withToken($token)->postJson('/kurulum/api/install', $body)->assertOk()->assertJsonPath('ok', true);
    expect($response->json('admin_password_reset_url'))->toContain('/api-panel/')
        ->and(User::query()->where('email', 'ajan@example.com')->exists())->toBeTrue();

    $this->withToken($token)->getJson('/kurulum/api/status')->assertNotFound(); // kurulduktan sonra kapalı
});

it('installs from install.json on the CLI with dry-run and json output', function (): void {
    $file = tempnam(sys_get_temp_dir(), 'inst');
    file_put_contents($file, json_encode(['site' => ['name' => 'CLI Mağaza', 'code' => 'web-kurulum', 'url' => 'http://localhost', 'prefix' => 'CLI'],
        'admin' => ['name' => 'Betik', 'email' => 'betik@example.com', 'path' => 'cli-panel', 'password_env' => 'TEST_INSTALL_ADMIN_PW']]));
    putenv('TEST_INSTALL_ADMIN_PW=CliParolasi2026');

    $this->artisan('store:install', ['--config' => $file, '--dry-run' => true, '--json' => true, '--env-file' => $this->env])
        ->expectsOutputToContain('"status": "planned"')->assertExitCode(0);
    expect(User::query()->where('email', 'betik@example.com')->exists())->toBeFalse();

    $this->artisan('store:install', ['--config' => $file, '--json' => true, '--env-file' => $this->env])
        ->expectsOutputToContain('"ok": true')->assertExitCode(0);
    expect(Hash::check('CliParolasi2026', User::query()->where('email', 'betik@example.com')->value('password')))->toBeTrue();

    file_put_contents($file, '{"site": {"code": "Kötü"}}');
    $this->artisan('store:install', ['--config' => $file, '--json' => true, '--force' => true, '--env-file' => $this->env])->assertExitCode(2);

    putenv('TEST_INSTALL_ADMIN_PW');
    File::delete($file);
});

it('signs the admin reset link exactly as Laravel validates it, on the new panel path', function (): void {
    $ctx = new InstallContext('web-kurulum', 'X', 'http://localhost', 'sade', 'TRY', ['tr'], 'WEB', 'yeni-panel', 'A', 'a@example.com', null, false);
    $url = Installer::resetUrl($ctx, 'a@example.com', 'tok123', (string) config('app.key'));

    expect($url)->toStartWith('http://localhost/yeni-panel/password-reset/reset?email=a%40example.com&token=tok123&signature=')
        ->and(URL::hasValidSignature(Request::create($url)))->toBeTrue()
        ->and(URL::hasValidSignature(Request::create(str_replace('tok123', 'tok124', $url))))->toBeFalse();
});
