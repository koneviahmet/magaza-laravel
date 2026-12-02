<?php

declare(strict_types=1);

namespace App\Support\Install;

use App\Domain\Legal\Actions\LegalDocumentActions;
use App\Domain\Legal\Enums\LegalDocumentType;
use App\Domain\Payment\PaymentManager;
use App\Models\User;
use App\Settings\InstallSettings;
use App\Settings\LegalSettings;
use App\Settings\PaymentSettings;
use App\Settings\PluginSettings;
use App\Settings\SeoSettings;
use App\Support\Auth\Roles;
use App\Support\Backup\RestoreDrill;
use App\Support\Media\ImageFormats;
use App\Support\Plugins\PluginManager;
use App\Support\Security\Turnstile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Throwable;

/**
 * Site sağlık ve yayın öncesi denetimi (SECURITY.md / PERFORMANCE.md kontrol listelerinin otomatik hâli).
 * Canlıda "uyarı" olan bazı maddeler "hata"ya döner. Gizli değerler hiçbir zaman çıktıya yazılmaz.
 */
final class Doctor
{
    public const string OK = 'ok';

    public const string WARN = 'uyarı';

    public const string FAIL = 'hata';

    public const string HEARTBEAT = 'scheduler:heartbeat';

    /** @var list<array{group: string, check: string, status: string, detail: string}> */
    private array $results = [];

    /** @return list<array{group: string, check: string, status: string, detail: string}> */
    public function run(): array
    {
        $this->results = [];
        $prod = app()->isProduction();
        $strict = fn (bool $ok): string => $ok ? self::OK : ($prod ? self::FAIL : self::WARN);

        // Çalışma ortamı
        $this->add('Ortam', 'PHP sürümü', version_compare(PHP_VERSION, '8.3.0', '>=') ? self::OK : self::FAIL, PHP_VERSION);
        $missing = array_values(array_filter(['intl', 'bcmath', 'gd', 'pdo_mysql', 'mbstring', 'exif', 'sodium', 'fileinfo'], fn (string $e): bool => ! extension_loaded($e)));
        $this->add('Ortam', 'PHP eklentileri', $missing === [] ? self::OK : self::FAIL, $missing === [] ? 'tamam' : 'eksik: '.implode(', ', $missing));
        $this->add('Ortam', 'Uygulama anahtarı', filled(config('app.key')) ? self::OK : self::FAIL, filled(config('app.key')) ? 'tanımlı' : 'APP_KEY boş');
        $this->add('Ortam', 'Hata ayıklama kapalı', $strict(! config('app.debug')), config('app.debug') ? 'APP_DEBUG=true' : 'kapalı');
        $url = (string) config('app.url');
        $this->add('Ortam', 'HTTPS adres', $strict(str_starts_with($url, 'https://')), $url);
        $this->add('Ortam', 'Site kodu', config('store.code') !== 'default' ? self::OK : self::WARN, (string) config('store.code'));
        foreach (['storage' => storage_path(), 'bootstrap/cache' => base_path('bootstrap/cache')] as $label => $dir) {
            $this->add('Ortam', "{$label} yazılabilir", is_writable($dir) ? self::OK : self::FAIL, $dir);
        }
        $this->add('Ortam', 'Ön yüz derlemesi', is_file(public_path('build/manifest.json')) ? self::OK : self::FAIL, is_file(public_path('build/manifest.json')) ? 'public/build' : 'npm run build çalıştırılmamış');
        $this->add('Ortam', 'Görsel biçimleri', ImageFormats::avifEnabled() ? self::OK : self::WARN, ImageFormats::describe());
        $this->add('Ortam', 'Medya bağlantısı', file_exists(public_path('storage')) ? self::OK : self::FAIL, file_exists(public_path('storage')) ? 'public/storage' : 'php artisan storage:link');

        // Altyapı
        $this->probe('Altyapı', 'Veritabanı', fn (): string => DB::connection()->getDatabaseName());
        $this->probe('Altyapı', 'Önbellek', function (): string {
            $token = bin2hex(random_bytes(4));
            Cache::put('doctor:probe', $token, 10);

            return Cache::pull('doctor:probe') === $token ? (string) config('cache.default') : throw new \RuntimeException('okuma/yazma başarısız');
        });
        $queue = (string) config('queue.default');
        $this->add('Altyapı', 'Kuyruk sürücüsü', $strict(! in_array($queue, ['sync', 'null'], true)), $queue);
        $mail = (string) config('mail.default');
        $this->add('Altyapı', 'E-posta sürücüsü', $strict(! in_array($mail, ['log', 'array'], true)), $mail);
        $beat = Cache::get(self::HEARTBEAT);
        $this->add('Altyapı', 'Zamanlayıcı (cron)', is_string($beat) && now()->diffInMinutes($beat, true) <= 5 ? self::OK : $strict(false), is_string($beat) ? 'son çalışma: '.$beat : 'çalıştığı görülmedi (schedule:run)');
        try {
            $masters = resolve(MasterSupervisorRepository::class)->all();
            $this->add('Altyapı', 'Horizon', $masters !== [] ? self::OK : $strict(false), $masters !== [] ? 'çalışıyor' : 'çalışmıyor');
        } catch (Throwable) {
            $this->add('Altyapı', 'Horizon', $strict(false), 'durum okunamadı (Redis?)');
        }

        // Kurulum ve güvenlik
        $install = $this->safe(fn () => resolve(InstallSettings::class));
        $installedAt = $install instanceof InstallSettings ? $install->installed_at : null;
        $version = $install instanceof InstallSettings ? $install->core_version : null;
        $this->add('Kurulum', 'Kurulum kaydı', $installedAt !== null ? self::OK : self::WARN, $installedAt !== null ? "sürüm {$version}" : 'store:install çalıştırılmamış');
        $this->add('Kurulum', 'Çekirdek sürümü güncel', $version === config('store.core_version') ? self::OK : self::WARN, 'kod '.config('store.core_version').' · kayıtlı '.($version ?? '—'));
        $leftover = filled(config('store.install_token')) || is_file(InstallState::dir().'/token.hash');
        $this->add('Kurulum', 'Kurulum sihirbazı kapalı', $installedAt === null || ! $leftover ? self::OK : self::WARN,
            $installedAt === null ? 'kurulmadı' : ($leftover ? 'INSTALL_TOKEN/belirteç dosyası duruyor — silin' : 'kapalı'));
        $superAdmins = $this->safe(fn () => User::query()->where('is_active', true)->whereHas('roles', fn ($q) => $q->where('name', Roles::SuperAdmin->value))->count()) ?? 0;
        $this->add('Güvenlik', 'Süper Admin', $superAdmins > 0 ? self::OK : self::FAIL, "{$superAdmins} etkin");
        $devAccount = $this->safe(fn () => User::query()->where('email', 'admin@admin.com')->where('is_active', true)->exists()) ?? false;
        $this->add('Güvenlik', 'Geliştirme hesabı kapalı', $strict(! $devAccount), $devAccount ? 'admin@admin.com etkin' : 'yok');
        $this->add('Güvenlik', 'Yönetici 2FA zorunlu', $prod || config('store.admin_require_2fa') ? self::OK : self::WARN, $prod ? 'canlıda her zaman' : (config('store.admin_require_2fa') ? 'açık' : 'yerelde kapalı'));
        $this->add('Güvenlik', 'Oturum çerezi güvenli', $strict((bool) config('session.secure')), config('session.secure') ? 'secure' : 'secure değil');
        $this->add('Güvenlik', 'HSTS', $prod ? ((bool) config('security.hsts.enabled') ? self::OK : self::WARN) : self::OK, config('security.hsts.enabled') ? 'açık' : 'kapalı');
        $this->add('Güvenlik', 'Bot koruması (Turnstile)', Turnstile::enabled() ? self::OK : self::WARN, Turnstile::enabled() ? 'açık' : 'anahtar girilmedi');
        $this->add('Güvenlik', 'Yedek şifresi', filled(config('backup.backup.password')) ? self::OK : $strict(false), filled(config('backup.backup.password')) ? 'tanımlı' : 'BACKUP_ARCHIVE_PASSWORD boş');
        $uploads = array_keys(array_filter(['THEMES_ALLOW_UPLOAD' => config('store.themes_allow_upload'), 'PLUGINS_ALLOW_UPLOAD' => config('store.plugins_allow_upload')]));
        $this->add('Güvenlik', 'Panelden kod yükleme kapalı', $uploads === [] ? self::OK : self::WARN, $uploads === [] ? 'kapalı' : implode(', ', $uploads).' açık — iş bitince kapatın');
        $plugins = $this->safe(fn () => resolve(PluginManager::class));
        if ($plugins instanceof PluginManager) {
            $failed = array_keys($this->safe(fn () => resolve(PluginSettings::class)->failed) ?? []);
            $this->add('Eklentiler', 'Güvenli mod kapalı', $plugins->safeMode() ? self::WARN : self::OK, $plugins->safeMode() ? 'PLUGINS_SAFE_MODE=true — eklentiler yüklenmiyor' : count($plugins->activeSlugs()).' etkin eklenti');
            $this->add('Eklentiler', 'Hata nedeniyle kapatılan eklenti yok', $failed === [] ? self::OK : self::WARN, $failed === [] ? 'yok' : implode(', ', $failed).' — Ayarlar → Eklentiler');
            $invalid = array_keys($plugins->repository()->invalid());
            $this->add('Eklentiler', 'Eklenti manifestleri geçerli', $invalid === [] ? self::OK : self::WARN, $invalid === [] ? 'geçerli' : implode(', ', $invalid));
        }
        $disks = (array) config('backup.backup.destination.disks');
        $this->add('Güvenlik', 'Uzak yedek hedefi', array_diff($disks, ['backups', 'local']) !== [] ? self::OK : self::WARN, implode(', ', $disks));

        $drill = Cache::get(RestoreDrill::LAST_RESULT);
        $drillAt = is_array($drill) && is_string($drill['at'] ?? null) ? $drill['at'] : null;
        $this->add('Güvenlik', 'Geri yükleme tatbikatı', $drillAt !== null && now()->diffInDays($drillAt, true) <= 35 ? self::OK : self::WARN, $drillAt !== null ? 'son: '.$drillAt : 'hiç yapılmadı (store:restore-drill)');

        // Mağaza
        $payments = $this->safe(fn () => resolve(PaymentSettings::class));
        $card = $payments !== null && in_array('card', $payments->enabled_methods, true);
        $cardReady = $card && $this->safe(fn () => resolve(PaymentManager::class)->isConfigured($payments->card_gateway)) === true && $payments->card_gateway !== 'fake';
        $this->add('Mağaza', 'Kartla ödeme', ! $card ? self::WARN : ($cardReady ? self::OK : $strict(false)), ! $card ? 'kapalı' : ($cardReady ? $payments->card_gateway : 'sağlayıcı anahtarları eksik veya test sağlayıcısı seçili'));
        $missingDocs = array_values(array_filter([LegalDocumentType::PreliminaryInformation, LegalDocumentType::DistanceSales, LegalDocumentType::PrivacyNotice, LegalDocumentType::CookiePolicy, LegalDocumentType::ReturnPolicy],
            fn (LegalDocumentType $t): bool => $this->safe(fn (): ?\App\Domain\Order\Models\LegalDocumentVersion => LegalDocumentActions::current($t)) === null));
        $this->add('Mağaza', 'Yasal metinler yayında', $missingDocs === [] ? self::OK : $strict(false), $missingDocs === [] ? 'tamam' : 'eksik: '.implode(', ', array_map(fn (LegalDocumentType $t): string => $t->getLabel(), $missingDocs)));
        $legal = $this->safe(fn () => resolve(LegalSettings::class));
        $title = $legal instanceof LegalSettings ? $legal->company_title : null;
        $mersis = $legal instanceof LegalSettings ? $legal->mersis_number : null;
        $this->add('Mağaza', 'Satıcı bilgileri', filled($title) && filled($mersis) ? self::OK : $strict(false), filled($title) ? $title : 'unvan/MERSİS girilmedi');
        $indexing = $this->safe(fn () => resolve(SeoSettings::class)->allow_indexing) ?? false;
        $this->add('Mağaza', 'Arama motoru dizinleme', $indexing ? self::OK : self::WARN, $indexing ? 'açık' : 'kapalı (canlıda açın)');

        return $this->results;
    }

    /** @param list<array{group: string, check: string, status: string, detail: string}> $results */
    public static function hasFailures(array $results): bool
    {
        return collect($results)->contains(fn (array $r): bool => $r['status'] === self::FAIL);
    }

    private function add(string $group, string $check, string $status, string $detail): void
    {
        $this->results[] = ['group' => $group, 'check' => $check, 'status' => $status, 'detail' => mb_substr($detail, 0, 120)];
    }

    private function probe(string $group, string $check, callable $fn): void
    {
        try {
            $this->add($group, $check, self::OK, (string) $fn());
        } catch (Throwable $e) {
            $this->add($group, $check, self::FAIL, mb_substr($e->getMessage(), 0, 100));
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T|null
     */
    private function safe(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (Throwable) {
            return null;
        }
    }
}
