<?php

declare(strict_types=1);

namespace App\Domain\Plugin\Actions;

use App\Models\User;
use App\Settings\PluginSettings;
use App\Support\Plugins\AbstractPlugin;
use App\Support\Plugins\PluginManager;
use App\Support\Plugins\PluginManifest;
use App\Support\Plugins\PluginMigrator;
use App\Support\Plugins\PluginValidator;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Eklentiyi etkinleştirir (Faz 22.2): uyumluluk → yapı denetimi → migration → izinler → yükleme → `activate()` → kayıt.
 * Aynı anda iki etkinleştirme çalışmaz (kilit). Hata: InvalidArgumentException (mesaj yöneticiye gösterilebilir).
 */
final readonly class ActivatePluginAction
{
    public function __construct(private PluginManager $plugins, private PluginMigrator $migrator) {}

    public function handle(string $slug, ?User $user = null): PluginManifest
    {
        if ($this->plugins->safeMode()) {
            throw new InvalidArgumentException('Güvenli mod açık (PLUGINS_SAFE_MODE=true): eklentiler etkinleştirilemez.');
        }

        return Cache::lock('plugins:lifecycle', 60)->block(10, function () use ($slug, $user): PluginManifest {
            $this->plugins->repository()->flush();
            $manifest = $this->plugins->repository()->find($slug) ?? throw new InvalidArgumentException("Eklenti bulunamadı: {$slug}");
            if ($this->plugins->isActive($slug)) {
                return $manifest;
            }

            $problem = $this->plugins->problem($manifest, [...$this->plugins->activeSlugs(), $slug]);
            if ($problem !== null) {
                throw new InvalidArgumentException($problem);
            }
            $problems = resolve(PluginValidator::class)->validate($manifest);
            if ($problems !== []) {
                throw new InvalidArgumentException('Eklenti kurallara uymuyor: '.implode(' ', array_slice($problems, 0, 3)));
            }

            try {
                $this->migrator->migrate($manifest);
            } catch (Throwable $e) {
                throw new InvalidArgumentException($e->getMessage(), previous: $e);
            }

            foreach (array_keys($manifest->permissions) as $key) {
                Permission::findOrCreate($manifest->permissionName($key), 'web');
            }
            resolve(PermissionRegistrar::class)->forgetCachedPermissions();

            $settings = resolve(PluginSettings::class);
            $failed = $settings->failed;
            unset($failed[$slug]);
            $settings->failed = $failed;
            $settings->active = [...array_diff($settings->active, [$slug]), $slug];
            $settings->save();

            $plugin = $this->plugins->load(app(), $slug);
            if (! $plugin instanceof AbstractPlugin || ! $this->plugins->isActive($slug)) { // boot hatası eklentiyi kapatmış olabilir
                throw new InvalidArgumentException('Eklenti yüklenemedi: '.($this->plugins->failure($slug)['message'] ?? 'bilinmeyen hata'));
            }

            try {
                $plugin->activate();
            } catch (Throwable $e) {
                $this->plugins->fail($slug, $e);

                throw new InvalidArgumentException('Eklentinin etkinleştirme adımı hata verdi: '.$e->getMessage(), previous: $e);
            }

            activity('plugin')->causedBy($user)->withProperties(['plugin' => $slug, 'version' => $manifest->version])->log('Eklenti etkinleştirildi');

            return $manifest;
        });
    }
}
