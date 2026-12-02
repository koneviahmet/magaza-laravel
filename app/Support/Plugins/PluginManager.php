<?php

declare(strict_types=1);

namespace App\Support\Plugins;

use App\Domain\Notification\Notifier;
use App\Settings\PluginSettings;
use App\Support\Auth\Permissions;
use App\Support\Blocks\BlockSanitizer;
use App\Support\Hooks\Hooks;
use App\Support\Packages\PackageArchive;
use App\Support\Theme\Shortcodes;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Eklenti yükleyicisi (Faz 22.1–22.4, K-092, K-093).
 *
 * - Her istekte `booting` aşamasında etkin eklentiler (bağımlılıklar önce) ServiceProvider olarak kaydedilir.
 * - Uyumsuz (çekirdek/bağımlılık sürümü) ya da yüklenirken/boot'ta hata veren eklenti otomatik kapatılır,
 *   hata `PluginSettings::$failed`'a yazılır ve yöneticilere panel bildirimi gider (site çalışmaya devam eder).
 * - `PLUGINS_SAFE_MODE=true`: hiçbir eklenti yüklenmez (ölümcül hata sonrası kurtarma).
 */
final class PluginManager
{
    /** @var array<string, AbstractPlugin> */
    private array $loaded = [];

    private bool $bootedActive = false;

    /** @var array<string, string> ad alanı → src klasörü (süreç geneli otomatik yükleyici) */
    private static array $namespaces = [];

    private static bool $autoloader = false;

    public function __construct(private readonly PluginRepository $repository) {}

    public function repository(): PluginRepository
    {
        return $this->repository;
    }

    public function safeMode(): bool
    {
        return (bool) config('store.plugins_safe_mode');
    }

    /** Etkin eklentileri yükler (idempotent). */
    public function loadActive(Application $app): void
    {
        if ($this->bootedActive) {
            return;
        }
        $this->bootedActive = true;

        if ($this->safeMode() || $this->repository->all() === []) {
            return;
        }

        foreach ($this->activeSlugs() as $slug) {
            $this->load($app, $slug);
        }
    }

    /** Eklentiyi (ve etkin bağımlılıklarını) kaydeder. Hata: eklenti kapatılır, null döner. */
    public function load(Application $app, string $slug, int $depth = 0): ?AbstractPlugin
    {
        if (isset($this->loaded[$slug])) {
            return $this->loaded[$slug];
        }

        $manifest = $this->repository->find($slug);
        if (! $manifest instanceof PluginManifest || $depth > 10) {
            return null;
        }

        $problem = $this->problem($manifest, [...$this->activeSlugs(), $slug]);
        if ($problem !== null) {
            $this->fail($slug, $problem);

            return null;
        }

        foreach (array_keys($manifest->requiresPlugins) as $dependency) {
            if (! $this->load($app, $dependency, $depth + 1) instanceof AbstractPlugin) {
                $this->fail($slug, "Bağımlılık yüklenemedi: {$dependency}");

                return null;
            }
        }

        try {
            $plugin = $this->instance($app, $manifest);
            $this->loaded[$slug] = $plugin;
            $app->register($plugin);

            return $plugin;
        } catch (Throwable $e) {
            unset($this->loaded[$slug]);
            $this->fail($slug, $e);

            return null;
        }
    }

    /** Sağlayıcı örneği (kaydetmeden) — kaldırma kancası ve panel için. */
    public function instance(Application $app, PluginManifest $manifest): AbstractPlugin
    {
        if (isset($this->loaded[$manifest->slug])) {
            return $this->loaded[$manifest->slug];
        }

        $this->autoload($manifest);
        $class = $manifest->provider;
        if (! class_exists($class) || ! is_subclass_of($class, AbstractPlugin::class)) {
            throw new RuntimeException("Sağlayıcı sınıfı bulunamadı ya da AbstractPlugin değil: {$class}");
        }

        $plugin = new $class($app);
        $plugin->setManifest($manifest);

        return $plugin;
    }

    /** @return array<string, AbstractPlugin> */
    public function loaded(): array
    {
        return $this->loaded;
    }

    /** Devre dışı bırakılınca bu istekteki kayıtları da kaldırır. */
    public function unload(string $slug): void
    {
        unset($this->loaded[$slug]);
        resolve(Hooks::class)->forgetSource('plugin:'.$slug);
        resolve(Shortcodes::class)->forgetSource('plugin:'.$slug);
    }

    /** @return list<string> */
    public function activeSlugs(): array
    {
        return array_values(array_filter($this->settings()->active ?? [], is_string(...)));
    }

    /** @phpstan-impure ayar her çağrıda okunur (etkinleştirme/hata sırasında değişir) */
    public function isActive(string $slug): bool
    {
        return in_array($slug, $this->activeSlugs(), true);
    }

    /** @return array{message: string, at: string}|null */
    public function failure(string $slug): ?array
    {
        return $this->settings()?->failed[$slug] ?? null;
    }

    /** "active" | "inactive" | "failed" | "incompatible" */
    public function status(PluginManifest $manifest): string
    {
        return match (true) {
            $this->isActive($manifest->slug) => 'active',
            $this->failure($manifest->slug) !== null => 'failed',
            $this->problem($manifest, [...$this->activeSlugs(), $manifest->slug], requireActive: false) !== null => 'incompatible',
            default => 'inactive',
        };
    }

    /**
     * Uyumsuzluk nedeni (yoksa null): çekirdek sürümü, bağımlılığın varlığı/sürümü/etkinliği.
     *
     * @param  list<string>  $active
     */
    public function problem(PluginManifest $manifest, array $active, bool $requireActive = true): ?string
    {
        try {
            PackageArchive::assertCore($manifest->requiresCore, 'Eklenti');
        } catch (\InvalidArgumentException $e) {
            return $e->getMessage();
        }

        foreach ($manifest->requiresPlugins as $slug => $constraint) {
            $dependency = $this->repository->find($slug);
            if (! $dependency instanceof PluginManifest) {
                return "Gerekli eklenti yok: {$slug} {$constraint}";
            }
            if (! PackageArchive::satisfies($dependency->version, $constraint)) {
                return "Gerekli eklenti {$slug} {$constraint} olmalı (kurulu: {$dependency->version}).";
            }
            if ($requireActive && ! in_array($slug, $active, true)) {
                return "Önce {$slug} eklentisini etkinleştirin.";
            }
        }

        return null;
    }

    /** @return list<string> Bu eklentiye bağlı ETKİN eklentiler */
    public function dependents(string $slug): array
    {
        return array_values(array_filter($this->activeSlugs(), fn (string $other): bool => array_key_exists($slug, $this->repository->find($other)->requiresPlugins ?? [])));
    }

    /**
     * Eklentiyi kapatır ve nedenini kaydeder; asla istisna fırlatmaz (yükleme sırasında çağrılır).
     */
    public function fail(string $slug, Throwable|string $error): void
    {
        $message = $error instanceof Throwable ? class_basename($error).': '.$error->getMessage() : $error;
        $message = mb_substr(str_replace(base_path().'/', '', $message), 0, 500);

        if ($error instanceof Throwable) {
            report($error);
        }
        Log::error('Eklenti devre dışı bırakıldı', ['plugin' => $slug, 'error' => $message]);
        $this->unload($slug);

        try {
            $settings = $this->settings();
            if (! $settings instanceof PluginSettings) {
                return;
            }
            $wasActive = in_array($slug, $settings->active, true);
            $settings->active = array_values(array_diff($settings->active, [$slug]));
            $settings->failed = [...$settings->failed, $slug => ['message' => $message, 'at' => now()->toIso8601String()]];
            $settings->save();

            if ($wasActive) {
                resolve(Notifier::class)->panel(Permissions::ManageSettings->value, "Eklenti kapatıldı: {$slug}", $message, null, 'danger');
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Ayar değeri: kayıtlı (temizlenmiş; secret çözülmüş) → varsayılan. */
    public function setting(string $slug, string $key, mixed $default = null): mixed
    {
        $field = $this->repository->find($slug)?->settings[$key] ?? null;
        if ($field === null) {
            return $default;
        }

        $stored = $this->settings()?->values[$slug][$key] ?? null;
        if (($field['type'] ?? 'text') === 'secret') {
            try {
                return is_string($stored) && $stored !== '' ? Crypt::decryptString($stored) : $default;
            } catch (Throwable) {
                return $default;
            }
        }

        $clean = $stored === null ? null : (BlockSanitizer::clean([$key => $field], [$key => $stored])[$key] ?? null);

        return $clean ?? $field['default'] ?? $default;
    }

    private function settings(): ?PluginSettings
    {
        try {
            $settings = resolve(PluginSettings::class);
            $settings->toArray();

            return $settings;
        } catch (Throwable) {
            return null; // ilk kurulum / ayar tablosu henüz yok
        }
    }

    private function autoload(PluginManifest $manifest): void
    {
        self::$namespaces[$manifest->namespace] = $manifest->path.'/src/';

        if (self::$autoloader) {
            return;
        }
        self::$autoloader = true;

        spl_autoload_register(static function (string $class): void {
            foreach (self::$namespaces as $namespace => $dir) {
                if (str_starts_with($class, $namespace)) {
                    $file = $dir.str_replace('\\', '/', substr($class, strlen($namespace))).'.php';
                    if (is_file($file)) {
                        require_once $file;
                    }

                    return;
                }
            }
        });
    }
}
