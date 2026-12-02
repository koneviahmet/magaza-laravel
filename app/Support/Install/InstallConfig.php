<?php

declare(strict_types=1);

namespace App\Support\Install;

use App\Support\Theme\Theme;
use App\Support\Theme\ThemeManager;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * install.json (docs/install.schema.json) → doğrulanmış kurulum girdisi (Faz 20.7). CLI `--config` ve kurulum API'si kullanır.
 *
 * Gizli değerler: dosyada `*_env` ile ortam değişkeni adı verilir (CLI); API gövdesinde doğrudan `password` alanı da kabul edilir.
 */
final readonly class InstallConfig
{
    /**
     * @param  array{host: string, port: int, database: string, username: string, password: string|null, create: bool, allow_nonempty: bool}|null  $database
     * @param  array{host: string, port: int, password: string|null}|null  $redis
     * @param  array{host: string, port: int, username: string|null, password: string|null, encryption: string|null, from: string, from_name: string}|null  $mail
     * @param  array{site_key: string, secret: string}|null  $turnstile
     */
    public function __construct(
        public InstallContext $context,
        public ?array $database,
        public ?array $redis,
        public ?array $mail,
        public ?array $turnstile,
        public bool $categories,
    ) {}

    /**
     * @param  array<string, mixed>  $json
     * @param  Closure(string): ?string  $secret  ortam değişkeni adından değer (CLI: getenv)
     * @return array{config: self|null, errors: list<string>}
     */
    public static function parse(array $json, Closure $secret): array
    {
        $get = fn (string $path, mixed $default = null): mixed => data_get($json, $path, $default);
        $pick = function (string $base) use ($get, $secret): ?string {
            $direct = $get("{$base}.password");
            if (is_string($direct) && $direct !== '') {
                return $direct;
            }
            $env = $get("{$base}.password_env");

            return is_string($env) && $env !== '' ? $secret($env) : null;
        };

        $themes = array_values(array_map(fn (Theme $t): string => $t->slug, resolve(ThemeManager::class)->repository()->all()));
        $site = (array) $get('site', []);
        $admin = (array) $get('admin', []);

        $input = [
            'code' => $site['code'] ?? null, 'name' => $site['name'] ?? null, 'url' => $site['url'] ?? null,
            'theme' => $get('theme', 'sade'), 'currency' => $site['currency'] ?? 'TRY', 'prefix' => $site['prefix'] ?? null,
            'adminPath' => $admin['path'] ?? null, 'adminName' => $admin['name'] ?? null, 'adminEmail' => $admin['email'] ?? null,
            'adminPassword' => $pick('admin'),
        ];
        $rules = InstallContext::rules($themes);
        $rules['locales'] = ['required', 'regex:/^[a-z]{2}(,[a-z]{2})*$/'];
        $input['locales'] = is_array($site['locales'] ?? null) ? implode(',', $site['locales']) : ($site['locales'] ?? 'tr');

        $errors = Validator::make($input, $rules)->errors()->all();

        $db = $get('database');
        if (is_array($db)) {
            $errors = [...$errors, ...Validator::make($db, [
                'host' => ['required', 'string', 'not_regex:/[\r\n]/'], 'port' => ['nullable', 'integer'],
                'database' => ['required', 'regex:/^[A-Za-z0-9_]{1,64}$/'], 'username' => ['required', 'string', 'not_regex:/[\r\n]/'],
            ])->errors()->all()];
        }

        if ($errors !== []) {
            return ['config' => null, 'errors' => array_values($errors)];
        }

        $redis = $get('redis');
        $mail = $get('mail');
        $turnstile = $get('turnstile');

        $config = new self(
            context: new InstallContext(
                (string) $input['code'], (string) $input['name'], (string) $input['url'], (string) $input['theme'], (string) $input['currency'],
                array_values(array_filter(explode(',', (string) $input['locales']))), (string) $input['prefix'], (string) $input['adminPath'],
                (string) $input['adminName'], mb_strtolower((string) $input['adminEmail']), $input['adminPassword'], (bool) $get('options.demo', false),
            ),
            database: is_array($db) ? [
                'host' => (string) $db['host'], 'port' => (int) ($db['port'] ?? 3306), 'database' => (string) $db['database'],
                'username' => (string) $db['username'], 'password' => $pick('database'), 'create' => (bool) ($db['create'] ?? false),
                'allow_nonempty' => (bool) ($db['allow_nonempty'] ?? false),
            ] : null,
            redis: is_array($redis) ? ['host' => (string) ($redis['host'] ?? '127.0.0.1'), 'port' => (int) ($redis['port'] ?? 6379), 'password' => $pick('redis')] : null,
            mail: is_array($mail) && filled($mail['host'] ?? null) ? [
                'host' => (string) $mail['host'], 'port' => (int) ($mail['port'] ?? 587), 'username' => isset($mail['username']) ? (string) $mail['username'] : null,
                'password' => $pick('mail'), 'encryption' => isset($mail['encryption']) ? (string) $mail['encryption'] : null,
                'from' => (string) ($mail['from'] ?? ''), 'from_name' => (string) ($site['name'] ?? ''),
            ] : null,
            turnstile: is_array($turnstile) && filled($turnstile['site_key'] ?? null) ? [
                'site_key' => (string) $turnstile['site_key'], 'secret' => (string) ($turnstile['secret'] ?? $secret((string) ($turnstile['secret_env'] ?? '')) ?? ''),
            ] : null,
            categories: (bool) $get('options.categories', false),
        );

        return ['config' => $config, 'errors' => []];
    }

    /**
     * Altyapıyı dener ve .env'e yazar; aynı süreçte kuruluma devam edebilmek için çalışma zamanı yapılandırmasını da günceller.
     *
     * @return list<string> hatalar (boşsa başarılı)
     */
    public function prepareEnvironment(EnvSetup $env, bool $dryRun = false): array
    {
        $errors = [];

        if ($this->database !== null) {
            $test = $env->testDatabase($this->database, $this->database['create'] && ! $dryRun);
            if (! $test['ok']) {
                $errors[] = 'Veritabanı: '.$test['error'];
            } elseif ($test['tables'] > 0 && ! $this->database['allow_nonempty']) {
                $errors[] = "Veritabanı boş değil ({$test['tables']} tablo); database.allow_nonempty=true ile onaylayın.";
            }
        }
        if ($this->redis !== null && ($error = $env->testRedis($this->redis)) !== null) {
            $errors[] = $error;
        }
        if ($errors !== [] || $dryRun) {
            return $errors;
        }

        if ($this->database !== null) {
            $env->writeDatabase($this->database);
            config([
                'database.default' => 'mysql',
                'database.connections.mysql.host' => $this->database['host'],
                'database.connections.mysql.port' => $this->database['port'],
                'database.connections.mysql.database' => $this->database['database'],
                'database.connections.mysql.username' => $this->database['username'],
                'database.connections.mysql.password' => (string) $this->database['password'],
            ]);
            DB::purge('mysql');
        }
        $env->writeCache($this->redis);
        if ($this->redis === null) {
            // Bu süreçte de Redis'e dokunma (ayarlar önbelleği vb.).
            config(['cache.default' => 'file', 'session.driver' => 'file', 'queue.default' => 'sync']);
        }
        if ($this->mail !== null) {
            $env->writeMail($this->mail);
        }
        if ($this->turnstile !== null && $this->turnstile['secret'] !== '') {
            $env->writeTurnstile($this->turnstile['site_key'], $this->turnstile['secret']);
        }

        return [];
    }
}
