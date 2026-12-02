<?php

declare(strict_types=1);

namespace App\Console\Commands\Plugin;

use App\Support\Plugins\PluginManager;
use App\Support\Plugins\PluginManifest;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Eklentileri listeler (kod, sürüm, kaynak, durum).')]
#[Signature('plugin:list')]
class PluginListCommand extends Command
{
    public function handle(PluginManager $plugins): int
    {
        $labels = ['active' => 'etkin', 'inactive' => 'kapalı', 'failed' => 'HATA — kapatıldı', 'incompatible' => 'uyumsuz'];

        $this->table(['Kod', 'Ad', 'Sürüm', 'Kaynak', 'Durum'], array_map(fn (PluginManifest $m): array => [
            $m->slug, $m->name, $m->version, $m->installed ? 'kurulu' : 'depo', $labels[$plugins->status($m)] ?? '',
        ], array_values($plugins->repository()->all())));

        foreach ($plugins->repository()->invalid() as $slug => $error) {
            $this->components->error("{$slug}: {$error}");
        }
        if ($plugins->safeMode()) {
            $this->components->warn('Güvenli mod açık (PLUGINS_SAFE_MODE): eklentiler yüklenmiyor.');
        }

        return self::SUCCESS;
    }
}
