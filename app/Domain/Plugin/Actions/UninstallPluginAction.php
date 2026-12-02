<?php

declare(strict_types=1);

namespace App\Domain\Plugin\Actions;

use App\Models\User;
use App\Settings\PluginSettings;
use App\Support\Plugins\PluginManager;
use App\Support\Plugins\PluginMigrator;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Eklentiyi kaldırır (Faz 22.2): `uninstall()` → migration'lar geri alınır (eklenti tabloları SİLİNİR) → izinler ve ayarlar silinir
 * → isteğe bağlı olarak kurulu (storage) dosyalar silinir. Depo içi eklentinin dosyalarına dokunulmaz. Önce devre dışı olmalı.
 */
final readonly class UninstallPluginAction
{
    public function __construct(private PluginManager $plugins, private PluginMigrator $migrator) {}

    public function handle(string $slug, ?User $user = null, bool $deleteFiles = false): void
    {
        $manifest = $this->plugins->repository()->find($slug) ?? throw new InvalidArgumentException("Eklenti bulunamadı: {$slug}");
        if ($this->plugins->isActive($slug)) {
            throw new InvalidArgumentException('Önce eklentiyi devre dışı bırakın.');
        }

        try {
            $this->plugins->instance(app(), $manifest)->uninstall();
        } catch (Throwable $e) {
            report($e); // kod bozuk olsa da veri temizliği sürer
        }

        try {
            $this->migrator->reset($manifest);
        } catch (Throwable $e) {
            throw new InvalidArgumentException($e->getMessage(), previous: $e);
        }

        Permission::query()->where('name', 'like', "plugin.{$slug}.%")->where('guard_name', 'web')->delete();
        resolve(PermissionRegistrar::class)->forgetCachedPermissions();

        $settings = resolve(PluginSettings::class);
        $values = $settings->values;
        $failed = $settings->failed;
        unset($values[$slug], $failed[$slug]);
        $settings->values = $values;
        $settings->failed = $failed;
        $settings->save();

        if ($deleteFiles && $manifest->installed) {
            File::deleteDirectory($manifest->path);
            $this->plugins->repository()->flush();
        }

        activity('plugin')->causedBy($user)->withProperties(['plugin' => $slug, 'files_deleted' => $deleteFiles && $manifest->installed])->log('Eklenti kaldırıldı');
    }
}
