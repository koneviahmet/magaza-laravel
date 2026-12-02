<?php

declare(strict_types=1);

namespace App\Console\Commands\Store;

use App\Support\Install\EnvSetup;
use App\Support\Install\InstallConfig;
use App\Support\Install\InstallContext;
use App\Support\Install\Installer;
use App\Support\Install\InstallRunner;
use App\Support\Install\InstallState;
use App\Support\Theme\ThemeManager;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\table;
use function Laravel\Prompts\text;

/**
 * Yeni mağaza sitesi kurulumu (docs/DEPLOY.md). Veritabanı bağlantısı .env'de hazır olmalıdır (Forge/Ploi bunu yönetir).
 * Şifreler seçenek olarak ALINMAZ (kabuk geçmişine düşer): yönetici şifresi istemle girilir; etkileşimsiz kurulumda
 * tek kullanımlık "şifre belirle" bağlantısı üretilir.
 */
#[Description('Yeni mağaza sitesini kurar: site bilgileri, veritabanı, roller, ayarlar, yönetici, (isteğe bağlı) demo veri.')]
#[Signature('store:install
        {--code= : Site kodu (a-z0-9-): sites/{code}, önbellek/oturum önekleri}
        {--name= : Mağaza adı}
        {--url= : Site adresi (canlıda https://)}
        {--theme= : Tema (themes/ altındaki)}
        {--currency=TRY : Para birimi}
        {--locales=tr : Diller (virgülle)}
        {--order-prefix= : Sipariş numarası öneki (örn. TSB)}
        {--admin-path= : Yönetim paneli yolu}
        {--admin-name= : Yönetici adı}
        {--admin-email= : Yönetici e-postası}
        {--demo : Demo katalog yükle}
        {--categories : sites/{code}/catalog/categories.php varsa kategori ağacını yükle}
        {--env-file= : Yazılacak .env yolu (varsayılan: proje kökündeki .env)}
        {--force : Kurulu sitede yeniden çalıştır (canlıda kapalı)}
        {--config= : install.json yolu (docs/install.schema.json) — etkileşimsiz, yapay zekâ/betik için}
        {--dry-run : --config ile: hiçbir şey yazmadan doğrula ve bağlantıları dene}
        {--json : --config ile: makine okur çıktı}')]
class InstallCommand extends Command
{
    public function handle(Installer $installer, ThemeManager $themes): int
    {
        $this->components->info('Mağaza kurulumu · çekirdek '.config('store.core_version'));

        if (Installer::isInstalled() && ! $this->option('force')) {
            $this->components->error('Bu site zaten kurulu. Güncelleme için: php artisan store:update');

            return self::FAILURE;
        }
        if ($this->option('force') && app()->isProduction()) {
            $this->components->error('--force canlı ortamda kullanılamaz.');

            return self::FAILURE;
        }

        if (filled($this->option('config'))) {
            return $this->fromConfig((string) $this->option('config'));
        }

        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            $this->components->error('Veritabanına bağlanılamadı. Önce .env içindeki DB_* değerlerini girin (Forge/Ploi bunu otomatik yapar).');

            return self::FAILURE;
        }

        $ctx = $this->collect($themes);
        if (! $ctx instanceof InstallContext) {
            return self::FAILURE;
        }

        table(['Alan', 'Değer'], [
            ['Site kodu', $ctx->code], ['Mağaza', $ctx->name], ['Adres', $ctx->url], ['Tema', $ctx->theme],
            ['Para birimi', $ctx->currency], ['Diller', implode(', ', $ctx->locales)], ['Sipariş öneki', $ctx->orderPrefix],
            ['Panel yolu', '/'.$ctx->adminPath], ['Yönetici', "{$ctx->adminName} <{$ctx->adminEmail}>"], ['Demo veri', $ctx->demo ? 'Evet' : 'Hayır'],
        ]);

        if ($this->input->isInteractive() && ! confirm('Kuruluma başlansın mı?', true)) {
            return self::FAILURE;
        }

        $envFile = (string) ($this->option('env-file') ?: base_path('.env'));
        $runner = resolve(InstallRunner::class);
        if ($this->option('force')) {
            InstallState::resetProgress();
        }

        $resetUrl = null;
        $adminExisted = false;
        foreach ($runner->steps($ctx, $envFile, (bool) $this->option('categories')) as $key => $step) {
            $result = null;
            $this->components->task($step['label'], function () use ($runner, $key, $step, &$result): bool {
                $result = $runner->run($key, $step);

                return $result['status'] === 'done';
            });

            if ($result === null || $result['status'] !== 'done') {
                $this->components->error("{$step['label']} başarısız: ".($result['message'] ?? ''));
                $this->line('Sorunu giderip --force ile yeniden çalıştırabilirsiniz (adımlar tekrar çalıştırılabilir).');

                return self::FAILURE;
            }
            if ($key === 'admin') {
                $resetUrl = str_starts_with((string) $result['message'], 'reset:') ? substr((string) $result['message'], 6) : null;
                $adminExisted = $result['message'] === 'zaten vardı';
            }
        }

        $this->newLine();
        $this->components->info('Kurulum tamamlandı.');
        $this->line('  Panel: '.rtrim($ctx->url, '/').'/'.$ctx->adminPath.' — ilk girişte iki adımlı doğrulama kurulur.');
        if ($adminExisted) {
            $this->line("  Yönetici zaten vardı: {$ctx->adminEmail}");
        } elseif ($resetUrl !== null) {
            $this->warn('  Yönetici şifresini bu tek kullanımlık bağlantıyla belirleyin (60 dk, bir kez gösterilir):');
            $this->line('  '.$resetUrl);
        }
        $this->line('  Sonraki adımlar: ödeme anahtarları ve yasal metinler panelden; zamanlayıcı + Horizon sunucuda (docs/DEPLOY.md).');
        $this->line('  Kontrol: php artisan store:doctor');

        return self::SUCCESS;
    }

    /**
     * install.json ile kurulum. Gizli değerler dosyada değil ortam değişkenlerinde (`*_env` alanları).
     * Çıkış kodları: 0 başarılı · 1 kurulum adımı başarısız · 2 girdi/bağlantı hatası.
     */
    private function fromConfig(string $path): int
    {
        $out = function (array $payload, int $code): int {
            if ($this->option('json')) {
                $this->line((string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            } else {
                foreach ($payload['errors'] ?? [] as $error) {
                    $this->components->error($error);
                }
                foreach ($payload['steps'] ?? [] as $step) {
                    $this->components->twoColumnDetail($step['label'], $step['status'].($step['message'] ? ' — '.$step['message'] : ''));
                }
                if (isset($payload['admin_password_reset_url'])) {
                    $this->warn('Yönetici şifresi belirleme bağlantısı (bir kez): '.$payload['admin_password_reset_url']);
                }
                $code === 0 ? $this->components->info($payload['summary'] ?? 'Tamam') : $this->components->error($payload['summary'] ?? 'Başarısız');
            }

            return $code;
        };

        $json = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($json)) {
            return $out(['ok' => false, 'errors' => ["install.json okunamadı ya da geçersiz JSON: {$path}"], 'summary' => 'Girdi hatası'], 2);
        }

        ['config' => $config, 'errors' => $errors] = InstallConfig::parse($json, fn (string $name): ?string => is_string($v = getenv($name)) && $v !== '' ? $v : null);
        if (! $config instanceof InstallConfig) {
            return $out(['ok' => false, 'errors' => $errors, 'summary' => 'Girdi hatası'], 2);
        }

        // Tüm adımlar AYNI .env dosyasına yazar (--env-file); proje .env'i yalnızca seçenek verilmediğinde.
        $envFile = (string) ($this->option('env-file') ?: base_path('.env'));
        $env = new EnvSetup($envFile);
        $runner = resolve(InstallRunner::class);

        if ($this->option('dry-run')) {
            $errors = $config->prepareEnvironment($env, dryRun: true);
            $steps = array_map(fn (string $k, array $s): array => ['step' => $k, 'label' => $s['label'], 'status' => 'planned', 'message' => null],
                array_keys($plan = $runner->steps($config->context, $envFile, $config->categories)), $plan);

            return $out(['ok' => $errors === [], 'errors' => $errors, 'steps' => $steps, 'summary' => $errors === [] ? 'Deneme başarılı; hiçbir şey yazılmadı.' : 'Deneme başarısız'], $errors === [] ? 0 : 2);
        }

        if (($errors = $config->prepareEnvironment($env)) !== []) {
            return $out(['ok' => false, 'errors' => $errors, 'summary' => 'Bağlantı hatası'], 2);
        }

        $results = $runner->runAll($config->context, $envFile, $config->categories, resume: ! $this->option('force'));
        $failed = collect($results)->firstWhere('status', 'failed');
        $admin = collect($results)->firstWhere('step', 'admin');
        $reset = is_array($admin) && str_starts_with((string) $admin['message'], 'reset:') ? substr((string) $admin['message'], 6) : null;

        return $out([
            'ok' => $failed === null,
            'steps' => array_map(fn (array $r): array => [...$r, 'message' => str_starts_with((string) $r['message'], 'reset:') ? 'şifre belirleme bağlantısı üretildi' : $r['message']], $results),
            'admin_url' => rtrim($config->context->url, '/').'/'.$config->context->adminPath,
            'admin_password_reset_url' => $reset,
            'summary' => $failed === null ? 'Kurulum tamamlandı. Kontrol: php artisan store:doctor' : 'Kurulum yarıda kaldı; hatayı giderip aynı komutu tekrar çalıştırın (tamamlanan adımlar atlanır).',
        ], $failed === null ? 0 : 1);
    }

    private function collect(ThemeManager $themes): ?InstallContext
    {
        $interactive = $this->input->isInteractive();
        $ask = function (string $option, string $label, string $default = '', ?callable $validate = null) use ($interactive): string {
            $given = $this->option($option);
            if (is_string($given) && $given !== '') {
                return $given;
            }

            return $interactive ? text($label, default: $default, required: true, validate: $validate) : $default;
        };

        $code = $ask('code', 'Site kodu (küçük harf, rakam, tire)', '', fn (string $v): ?string => InstallContext::validCode($v) ? null : '2–20 karakter: a-z, 0-9, -');
        $name = $ask('name', 'Mağaza adı');
        $url = $ask('url', 'Site adresi', 'https://');
        $themeOptions = collect($themes->repository()->all())->mapWithKeys(fn ($t): array => [$t->slug => $t->name])->all();
        $theme = (string) ($this->option('theme') ?: ($interactive ? select('Tema', $themeOptions, 'sade') : 'sade'));
        $currency = (string) ($this->option('currency') ?: 'TRY');
        $locales = array_values(array_filter(array_map(trim(...), explode(',', (string) ($this->option('locales') ?: 'tr')))));
        $prefix = $ask('order-prefix', 'Sipariş numarası öneki', Str::upper(Str::substr(preg_replace('/[^a-z]/', '', $code) ?: 'ORD', 0, 3)));
        $adminPath = $ask('admin-path', 'Yönetim paneli yolu', 'yonetim-'.Str::lower(Str::random(4)));
        $adminName = $ask('admin-name', 'Yönetici adı soyadı');
        $adminEmail = $ask('admin-email', 'Yönetici e-postası');
        $adminPassword = $interactive ? password('Yönetici şifresi', required: true, hint: 'En az 12 karakter; harf, büyük-küçük, rakam.') : null;
        $demo = $this->option('demo') || ($interactive && confirm('Demo katalog yüklensin mi?', ! app()->isProduction()));

        $validator = Validator::make(
            ['code' => $code, 'name' => $name, 'url' => $url, 'theme' => $theme, 'currency' => $currency, 'prefix' => $prefix, 'adminPath' => $adminPath, 'adminName' => $adminName, 'adminEmail' => $adminEmail] + ['adminPassword' => $adminPassword],
            InstallContext::rules(array_keys($themeOptions)),
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return null;
        }

        return new InstallContext($code, $name, $url, $theme, $currency, $locales, $prefix, $adminPath, $adminName, $adminEmail, $adminPassword, $demo);
    }
}
