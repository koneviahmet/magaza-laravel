<?php

declare(strict_types=1);

namespace App\Support\Plugins;

use App\Support\Hooks\Hooks;
use App\Support\Theme\Shortcodes;
use Closure;
use Filament\Panel;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use LogicException;
use Throwable;

/**
 * Eklentinin ana sınıfı (Faz 22.2) — bir Laravel ServiceProvider.
 *
 * Çekirdek bunu yükler: görünümler (`plugin-{slug}::`), JSON çevirileri, migration yolu, `routes/web.php` (web ara katmanı).
 * Eklenti `registerPlugin()` / `bootPlugin()` içinde kendi kayıtlarını yapar; `boot` hatası eklentiyi otomatik kapatır (güvenli mod).
 *
 * Kurallar (docs/PLUGINS.md): çekirdek tablolara doğrudan yazma yok (Action/olay kullanılır), tablolar `plg_{slug}_` önekli,
 * `env()` yok (ayarlar `setting()`), dış istekler yalnızca kullanıcı ayarladığı adreslere.
 */
abstract class AbstractPlugin extends ServiceProvider
{
    private ?PluginManifest $manifest = null;

    final public function setManifest(PluginManifest $manifest): void
    {
        $this->manifest = $manifest;
    }

    final public function manifest(): PluginManifest
    {
        return $this->manifest ?? throw new LogicException(static::class.' manifest olmadan yüklendi.');
    }

    final public function register(): void
    {
        $m = $this->manifest();

        if (is_dir($m->path.'/resources/views')) {
            $this->loadViewsFrom($m->path.'/resources/views', 'plugin-'.$m->slug);
        }
        if (is_dir($m->path.'/lang')) {
            $this->loadJsonTranslationsFrom($m->path.'/lang');
        }
        if (($migrations = $m->migrationsPath()) !== null) {
            $this->loadMigrationsFrom($migrations);
        }

        $this->registerPlugin();
    }

    final public function boot(): void
    {
        $m = $this->manifest();

        try {
            if (is_file($m->path.'/routes/web.php') && ! $this->app->routesAreCached()) {
                Route::middleware('web')->group($m->path.'/routes/web.php');
            }
            $this->bootPlugin();
        } catch (Throwable $e) {
            resolve(PluginManager::class)->fail($m->slug, $e);
        }
    }

    /** Bağlama/servis kaydı (container). */
    protected function registerPlugin(): void {}

    /** Kanca, olay dinleyici, kısa kod, blok kaydı. */
    protected function bootPlugin(): void {}

    /** Yönetim paneli: `$panel->resources([...])`, `->pages([...])`, `->widgets([...])`. */
    public function panel(Panel $panel): void {}

    /** Etkinleştirmede (migration'lardan ve izinlerden SONRA) bir kez. */
    public function activate(): void {}

    /** Devre dışı bırakmada. Veri silinmez. */
    public function deactivate(): void {}

    /** Kaldırmada (veri silme onaylandıktan sonra, migration'lar geri alınmadan ÖNCE). */
    public function uninstall(): void {}

    /** Ayar değeri: kayıtlı (temizlenmiş; secret çözülmüş) → plugin.json varsayılanı → $default. */
    public function setting(string $key, mixed $default = null): mixed
    {
        return resolve(PluginManager::class)->setting($this->manifest()->slug, $key, $default);
    }

    /**
     * Eylem kancası. Dize: eklentinin görünümü (`resources/views/{ad}.blade.php`; ilk argüman `$arg`).
     * Closure: kancanın argümanlarını alır (ör. `fn (ProductPage $p) => $this->view('x', [...])`).
     */
    protected function action(string $hook, string|Closure $handler, int $priority = 10): void
    {
        $slug = $this->manifest()->slug;
        $callback = is_string($handler)
            ? fn (mixed ...$args): View => resolve(Factory::class)->first(["plugin-{$slug}::{$handler}"], ['arg' => $args[0] ?? null, 'args' => $args])
            : $handler;

        resolve(Hooks::class)->addAction($hook, $callback, $priority, $this->manifest()->source());
    }

    /**
     * Eklentinin görünümü: `resources/views/{ad}.blade.php` (`plugin-{slug}::{ad}`).
     *
     * @param  array<string, mixed>  $data
     */
    protected function view(string $name, array $data = []): View
    {
        return resolve(Factory::class)->first(['plugin-'.$this->manifest()->slug.'::'.$name], $data);
    }

    /** @param Closure(mixed, mixed...): mixed $callback */
    protected function filter(string $hook, Closure $callback, int $priority = 10): void
    {
        resolve(Hooks::class)->addFilter($hook, $callback, $priority, $this->manifest()->source());
    }

    /** @param Closure(array<string, string>, string): mixed $render */
    protected function shortcode(string $name, Closure $render): void
    {
        resolve(Shortcodes::class)->register($name, $render, $this->manifest()->source());
    }
}
