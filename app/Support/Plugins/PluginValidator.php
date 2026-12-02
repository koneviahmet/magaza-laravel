<?php

declare(strict_types=1);

namespace App\Support\Plugins;

use Illuminate\Support\Facades\File;

/**
 * Eklenti yapısı denetimi (Faz 22, `plugin:validate`, paket kurulumu, etkinleştirme).
 *
 * Eklenti kodu güvenilir koddur (K-092) — bu bir kum havuzu değil, mimari kuralların otomatik incelemesidir:
 * sağlayıcı dosyası yerinde mi, migration'lar yalnızca `plg_{slug}_` tablolarına mı dokunuyor, ham SQL / `env()` var mı.
 */
final class PluginValidator
{
    /** @return list<string> sorunlar (boş = temiz) */
    public function validate(PluginManifest $plugin): array
    {
        $problems = [];

        $relative = str_replace('\\', '/', substr($plugin->provider, strlen($plugin->namespace)));
        if (! is_file($plugin->path.'/src/'.$relative.'.php')) {
            $problems[] = "Sağlayıcı dosyası yok: src/{$relative}.php";
        }

        foreach ($this->phpFiles($plugin->path) as $file) {
            $code = (string) file_get_contents($file);
            $name = str_replace($plugin->path.'/', '', $file);
            if (preg_match('/(?<![\w>:$])env\s*\(/', $code)) {
                $problems[] = "{$name}: env() kullanmayın; ayarları plugin.json \"settings\" ile tanımlayın.";
            }
        }

        if (($dir = $plugin->migrationsPath()) !== null) {
            foreach (File::files($dir) as $file) {
                $code = $file->getContents();
                if (preg_match_all('/Schema::(?:connection\([^)]*\)->)?(create|table|drop|dropIfExists|rename)\(\s*[\'"]([^\'"]+)[\'"]/', $code, $m, PREG_SET_ORDER)) {
                    foreach ($m as [, $op, $table]) {
                        if (! str_starts_with($table, $plugin->tablePrefix())) {
                            $problems[] = "{$file->getFilename()}: Schema::{$op}('{$table}') — eklenti tabloları {$plugin->tablePrefix()} ile başlamalı, çekirdek tablolar değiştirilemez.";
                        }
                    }
                }
                if (preg_match('/DB::(statement|unprepared|raw)\s*\(/', $code)) {
                    $problems[] = "{$file->getFilename()}: ham SQL (DB::statement/unprepared/raw) migration'da kullanılamaz.";
                }
            }
        }

        return $problems;
    }

    /** @return list<string> */
    private function phpFiles(string $dir): array
    {
        $files = [];
        foreach (File::allFiles($dir) as $file) {
            if ($file->getExtension() === 'php' && ! str_contains($file->getPathname(), '/vendor/') && ! str_contains($file->getPathname(), '/tests/')) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }
}
