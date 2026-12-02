<?php

declare(strict_types=1);

namespace App\Support\Plugins;

use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Eklenti migration'ları (Faz 22.2): etkinleştirmede `migrate`, kaldırmada `migrate:reset` — yalnızca eklentinin klasörü.
 * Bağlantı: `store.plugins_migration_connection` (boş = varsayılan). Testler DDL'i ayrı oturumda çalıştırmak için kullanır.
 */
final class PluginMigrator
{
    public function migrate(PluginManifest $plugin): void
    {
        $this->run('migrate', $plugin);
    }

    public function reset(PluginManifest $plugin): void
    {
        $this->run('migrate:reset', $plugin);
    }

    private function run(string $command, PluginManifest $plugin): void
    {
        $path = $plugin->migrationsPath();
        if ($path === null) {
            return;
        }

        $options = ['--path' => [$path], '--realpath' => true, '--force' => true];
        if (is_string($connection = config('store.plugins_migration_connection')) && $connection !== '') {
            $options['--database'] = $connection;
        }

        if (Artisan::call($command, $options) !== 0) {
            throw new RuntimeException("{$plugin->slug} migration'ları çalışmadı: ".mb_substr(trim(Artisan::output()), 0, 300));
        }
    }
}
