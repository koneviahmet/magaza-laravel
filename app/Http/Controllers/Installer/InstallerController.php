<?php

declare(strict_types=1);

namespace App\Http\Controllers\Installer;

use App\Domain\Shared\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Support\Install\Doctor;
use App\Support\Install\EnvSetup;
use App\Support\Install\InstallContext;
use App\Support\Install\InstallRunner;
use App\Support\Install\InstallState;
use App\Support\Install\Requirements;
use App\Support\Theme\Theme;
use App\Support\Theme\ThemeManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web kurulum sihirbazı (/kurulum, Faz 20). Kapı: InstallerGate (K-087). Adımlar InstallRunner'da (CLI ile ortak).
 * Oturumda yalnızca sihirbaz verisi tutulur; veritabanı/SMTP parolaları doğrudan .env'e yazılır, yönetici parolası
 * şifreli tutulur ve kurulum bitince silinir.
 */
class InstallerController extends Controller
{
    /** @var array<string, string> adres → başlık (sıra önemli) */
    public const array STEPS = [
        'gereksinimler' => 'Sistem gereksinimleri',
        'veritabani' => 'Veritabanı ve önbellek',
        'magaza' => 'Mağaza bilgileri',
        'tema' => 'Tema',
        'yonetici' => 'Yönetici hesabı',
        'secenekler' => 'İsteğe bağlı ayarlar',
        'kurulum' => 'Kurulum',
    ];

    public function welcome(Request $request): View|RedirectResponse
    {
        if ($request->session()->get('installer.authorized') === true) {
            return to_route('installer.step', $this->nextStep($request));
        }

        return $this->page('welcome', 'Kuruluma hoş geldiniz');
    }

    public function token(Request $request): RedirectResponse
    {
        $key = 'installer-token:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['token' => 'Çok fazla deneme. '.RateLimiter::availableIn($key).' sn sonra tekrar deneyin.']);
        }

        if (! InstallState::verifyToken((string) $request->input('token'))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['token' => 'Belirteç geçersiz.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put('installer.authorized', true);

        return to_route('installer.step', $this->nextStep($request));
    }

    public function show(Request $request, string $step): View|RedirectResponse
    {
        abort_unless(array_key_exists($step, self::STEPS), 404);
        if (($guard = $this->guardOrder($request, $step)) instanceof RedirectResponse) {
            return $guard;
        }

        $data = (array) $request->session()->get('installer.data', []);

        return $this->page($step, self::STEPS[$step], match ($step) {
            'gereksinimler' => ['requirements' => $items = Requirements::check(), 'passes' => Requirements::passes($items)],
            'veritabani' => ['db' => $data['db'] ?? ['host' => '127.0.0.1', 'port' => 3306, 'database' => '', 'username' => ''], 'redis' => $data['redis'] ?? null],
            'magaza' => ['site' => $data['site'] ?? ['url' => $request->getSchemeAndHttpHost(), 'currency' => 'TRY', 'locales' => 'tr'], 'currencies' => Currency::cases()],
            'tema' => ['themes' => resolve(ThemeManager::class)->repository()->all(), 'selected' => $data['theme'] ?? 'sade'],
            'yonetici' => ['admin' => array_diff_key((array) ($data['admin'] ?? []), ['password' => 1]), 'suggestedPath' => $data['admin']['path'] ?? 'yonetim-'.Str::lower(Str::random(5))],
            'secenekler' => ['options' => $data['options'] ?? [], 'hasCategories' => is_file(base_path('sites/'.($data['site']['code'] ?? '_').'/catalog/categories.php'))],
            'kurulum' => ['runSteps' => $this->runner($request)?->steps($this->context($request), InstallState::envFile(), (bool) ($data['options']['categories'] ?? false)) ?? [], 'progress' => InstallState::progress()],
        });
    }

    public function save(Request $request, string $step): RedirectResponse
    {
        abort_unless(array_key_exists($step, self::STEPS) && $step !== 'kurulum', 404);
        $data = (array) $request->session()->get('installer.data', []);
        $env = EnvSetup::default();

        switch ($step) {
            case 'gereksinimler':
                abort_unless(Requirements::passes(Requirements::check()), 422, 'Kritik gereksinimler karşılanmıyor.');
                break;

            case 'veritabani':
                $v = $request->validate([
                    'db.host' => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'],
                    'db.port' => ['required', 'integer', 'between:1,65535'],
                    'db.database' => ['required', 'regex:/^[A-Za-z0-9_]{1,64}$/'],
                    'db.username' => ['required', 'string', 'max:100', 'not_regex:/[\r\n]/'],
                    'db.password' => ['nullable', 'string', 'max:200', 'not_regex:/[\r\n]/'],
                    'db.create' => ['nullable', 'boolean'],
                    'db.allow_nonempty' => ['nullable', 'boolean'],
                    'redis.enabled' => ['nullable', 'boolean'],
                    'redis.host' => ['required_if:redis.enabled,1', 'nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
                    'redis.port' => ['required_if:redis.enabled,1', 'nullable', 'integer', 'between:1,65535'],
                    'redis.password' => ['nullable', 'string', 'max:200', 'not_regex:/[\r\n]/'],
                ]);
                $db = ['host' => $v['db']['host'], 'port' => (int) $v['db']['port'], 'database' => $v['db']['database'], 'username' => $v['db']['username'], 'password' => $v['db']['password'] ?? null];
                $test = $env->testDatabase($db, (bool) ($v['db']['create'] ?? false));
                if (! $test['ok']) {
                    throw ValidationException::withMessages(['db.host' => $test['error']]);
                }
                if ($test['tables'] > 0 && ! ($v['db']['allow_nonempty'] ?? false)) {
                    throw ValidationException::withMessages(['db.database' => "Veritabanında {$test['tables']} tablo var. Boş bir veritabanı kullanın ya da \"dolu veritabanına kur\" seçeneğini işaretleyin."]);
                }
                $redis = null;
                if ($v['redis']['enabled'] ?? false) {
                    $redis = ['host' => (string) $v['redis']['host'], 'port' => (int) $v['redis']['port'], 'password' => $v['redis']['password'] ?? null];
                    if (($error = $env->testRedis($redis)) !== null) {
                        throw ValidationException::withMessages(['redis.host' => $error]);
                    }
                }
                $env->writeDatabase($db);
                $env->writeCache($redis);
                $data['db'] = array_diff_key($db, ['password' => 1]); // parola yalnızca .env'de
                $data['redis'] = $redis !== null ? array_diff_key($redis, ['password' => 1]) : null;
                break;

            case 'magaza':
                $v = $request->validate([
                    'site.name' => ['required', 'string', 'max:100'],
                    'site.code' => ['required', 'regex:/^[a-z0-9][a-z0-9-]{1,19}$/'],
                    'site.url' => ['required', 'url', 'max:255', app()->isProduction() ? 'starts_with:https://' : 'starts_with:http'],
                    'site.currency' => ['required', 'in:'.implode(',', array_map(fn (Currency $c): string => $c->value, Currency::cases()))],
                    'site.locales' => ['required', 'regex:/^[a-z]{2}(,[a-z]{2})*$/'],
                    'site.prefix' => ['required', 'regex:/^[A-Z0-9]{2,6}$/'],
                ]);
                $data['site'] = $v['site'];
                break;

            case 'tema':
                $themes = array_map(fn (Theme $t): string => $t->slug, resolve(ThemeManager::class)->repository()->all());
                $data['theme'] = $request->validate(['theme' => ['required', 'in:'.implode(',', $themes)]])['theme'];
                break;

            case 'yonetici':
                $v = $request->validate([
                    'admin.name' => ['required', 'string', 'max:100'],
                    'admin.email' => ['required', 'email', 'max:190'],
                    'admin.password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
                    'admin.path' => ['required', 'regex:/^[a-z0-9][a-z0-9-]{2,40}$/', 'not_in:admin,yonetim-panel,giris,hesabim,kurulum'],
                ]);
                $data['admin'] = ['name' => $v['admin']['name'], 'email' => mb_strtolower($v['admin']['email']), 'path' => $v['admin']['path'], 'password' => encrypt($v['admin']['password'])];
                break;

            case 'secenekler':
                $v = $request->validate([
                    'options.demo' => ['nullable', 'boolean'],
                    'options.categories' => ['nullable', 'boolean'],
                    'mail.host' => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
                    'mail.port' => ['required_with:mail.host', 'nullable', 'integer', 'between:1,65535'],
                    'mail.username' => ['nullable', 'string', 'max:190', 'not_regex:/[\r\n]/'],
                    'mail.password' => ['nullable', 'string', 'max:200', 'not_regex:/[\r\n]/'],
                    'mail.encryption' => ['nullable', 'in:tls,ssl'],
                    'mail.from' => ['required_with:mail.host', 'nullable', 'email'],
                    'turnstile.site_key' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]*$/'],
                    'turnstile.secret' => ['required_with:turnstile.site_key', 'nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_.-]*$/'],
                ]);
                $data['options'] = ['demo' => (bool) ($v['options']['demo'] ?? false), 'categories' => (bool) ($v['options']['categories'] ?? false)];
                if (filled($v['mail']['host'] ?? null)) {
                    $mail = $this->mailConfig($v, $data);
                    if ($request->boolean('test_mail') && ($error = $env->testMail($mail, (string) ($data['admin']['email'] ?? $mail['from']))) !== null) {
                        throw ValidationException::withMessages(['mail.host' => $error]);
                    }
                    $env->writeMail($mail);
                    $data['options']['mail'] = $mail['host'];
                }
                if (filled($v['turnstile']['site_key'] ?? null)) {
                    $env->writeTurnstile((string) $v['turnstile']['site_key'], (string) $v['turnstile']['secret']);
                    $data['options']['turnstile'] = true;
                }
                break;
        }

        $request->session()->put('installer.data', $data);
        $request->session()->put("installer.completed.{$step}", true);

        if ($step === 'secenekler' && $request->boolean('test_mail')) {
            return back()->with('installer_status', 'Deneme e-postası gönderildi; ayarlar kaydedildi.');
        }

        return to_route('installer.step', $this->nextStep($request));
    }

    /** Kurulum adımını çalıştırır (sihirbaz sayfası adımları sırayla çağırır). */
    public function run(Request $request, string $key): JsonResponse
    {
        $runner = $this->runner($request) ?? abort(409, 'Önce tüm sihirbaz adımlarını tamamlayın.');
        $data = (array) $request->session()->get('installer.data', []);
        $steps = $runner->steps($this->context($request), InstallState::envFile(), (bool) ($data['options']['categories'] ?? false));
        abort_unless(array_key_exists($key, $steps), 404);

        @set_time_limit(300);
        $result = $runner->run($key, $steps[$key]);

        if ($key === 'finish' && $result['status'] === 'done') {
            $request->session()->put('installer.finished', true);
        }

        // Web akışında yönetici parolası verildiği için sıfırlama bağlantısı oluşmaz; yine de yanıta konmaz.
        return response()->json([...$result, 'message' => str_starts_with((string) $result['message'], 'reset:') ? null : $result['message']]);
    }

    public function done(Request $request): View
    {
        $data = (array) $request->session()->get('installer.data', []);
        $request->session()->forget(['installer.data.admin.password', 'installer.authorized']);
        $checks = rescue(fn (): array => resolve(Doctor::class)->run(), [], false);

        return $this->page('done', 'Kurulum tamamlandı', [
            'adminUrl' => rtrim((string) ($data['site']['url'] ?? url('/')), '/').'/'.($data['admin']['path'] ?? 'yonetim'),
            'storeUrl' => (string) ($data['site']['url'] ?? url('/')),
            'checks' => array_values(array_filter($checks, fn (array $c): bool => $c['status'] !== Doctor::OK)),
        ]);
    }

    /** Gizli değerler çıkarılmış install.json (aynı kurulumu başka sunucuda tekrarlamak için). */
    public function config(Request $request): Response
    {
        $data = (array) $request->session()->get('installer.data', []);
        $json = [
            '$schema' => './docs/install.schema.json',
            'site' => $data['site'] ?? [],
            'theme' => $data['theme'] ?? 'sade',
            'admin' => ['name' => $data['admin']['name'] ?? '', 'email' => $data['admin']['email'] ?? '', 'path' => $data['admin']['path'] ?? '', 'password_env' => 'INSTALL_ADMIN_PASSWORD'],
            'database' => [...($data['db'] ?? []), 'password_env' => 'DB_PASSWORD'],
            'redis' => isset($data['redis']) && is_array($data['redis']) ? [...$data['redis'], 'password_env' => 'REDIS_PASSWORD'] : null,
            'options' => array_intersect_key((array) ($data['options'] ?? []), ['demo' => 1, 'categories' => 1]),
        ];

        return response((string) json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => 'attachment; filename="install.json"',
        ]);
    }

    /** @var array<string, view-string> sayfa → görünüm */
    private const array VIEWS = [
        'welcome' => 'installer.welcome', 'done' => 'installer.done', 'gereksinimler' => 'installer.gereksinimler',
        'veritabani' => 'installer.veritabani', 'magaza' => 'installer.magaza', 'tema' => 'installer.tema',
        'yonetici' => 'installer.yonetici', 'secenekler' => 'installer.secenekler', 'kurulum' => 'installer.kurulum',
    ];

    /** @param array<string, mixed> $extra */
    private function page(string $page, string $title, array $extra = []): View
    {
        return view(self::VIEWS[$page], ['title' => $title, 'steps' => self::STEPS, ...$extra]);
    }

    private function nextStep(Request $request): string
    {
        foreach (array_keys(self::STEPS) as $step) {
            if ($step === 'kurulum' || $request->session()->get("installer.completed.{$step}") !== true) {
                return $step;
            }
        }

        return 'kurulum';
    }

    /** Önceki adımlar tamamlanmadan ileri atlanamaz. */
    private function guardOrder(Request $request, string $step): ?RedirectResponse
    {
        foreach (array_keys(self::STEPS) as $s) {
            if ($s === $step) {
                return null;
            }
            if ($request->session()->get("installer.completed.{$s}") !== true) {
                return to_route('installer.step', $s);
            }
        }

        return null;
    }

    private function runner(Request $request): ?InstallRunner
    {
        foreach (array_keys(self::STEPS) as $s) {
            if ($s !== 'kurulum' && $request->session()->get("installer.completed.{$s}") !== true) {
                return null;
            }
        }

        return resolve(InstallRunner::class);
    }

    private function context(Request $request): InstallContext
    {
        $d = (array) $request->session()->get('installer.data', []);
        $password = isset($d['admin']['password']) ? (string) decrypt($d['admin']['password']) : null;

        return new InstallContext(
            code: (string) $d['site']['code'],
            name: (string) $d['site']['name'],
            url: (string) $d['site']['url'],
            theme: (string) ($d['theme'] ?? 'sade'),
            currency: (string) $d['site']['currency'],
            locales: array_values(array_filter(explode(',', (string) $d['site']['locales']))),
            orderPrefix: (string) $d['site']['prefix'],
            adminPath: (string) $d['admin']['path'],
            adminName: (string) $d['admin']['name'],
            adminEmail: (string) $d['admin']['email'],
            adminPassword: $password,
            demo: (bool) ($d['options']['demo'] ?? false),
        );
    }

    /**
     * @param  array<string, mixed>  $v
     * @param  array<string, mixed>  $data
     * @return array{host: string, port: int, username: string|null, password: string|null, encryption: string|null, from: string, from_name: string}
     */
    private function mailConfig(array $v, array $data): array
    {
        return [
            'host' => (string) $v['mail']['host'],
            'port' => (int) $v['mail']['port'],
            'username' => $v['mail']['username'] ?? null,
            'password' => $v['mail']['password'] ?? null,
            'encryption' => $v['mail']['encryption'] ?? null,
            'from' => (string) $v['mail']['from'],
            'from_name' => (string) ($data['site']['name'] ?? config('app.name')),
        ];
    }
}
