<?php

declare(strict_types=1);

namespace App\Console\Commands\Plugin;

use App\Support\Plugins\PluginPackages;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Description('Zip paketinden eklenti kurar (storage/app/plugins). Etkinleştirmek için plugin:enable.')]
#[Signature('plugin:install {zip : Paket yolu} {--force : Aynı kodlu kurulu eklentinin üzerine yaz}')]
class PluginInstallCommand extends Command
{
    public function handle(PluginPackages $packages): int
    {
        try {
            $plugin = $packages->install((string) $this->argument('zip'), (bool) $this->option('force'));
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
        activity('plugin')->withProperties(['plugin' => $plugin->slug, 'version' => $plugin->version, 'via' => 'cli'])->log('Eklenti yüklendi');
        $this->components->info("{$plugin->name} {$plugin->version} kuruldu: {$plugin->path}");

        return self::SUCCESS;
    }
}
