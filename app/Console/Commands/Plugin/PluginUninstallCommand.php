<?php

declare(strict_types=1);

namespace App\Console\Commands\Plugin;

use App\Domain\Plugin\Actions\UninstallPluginAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Description('Devre dışı eklentiyi kaldırır: tabloları, izinleri ve ayarları SİLİNİR (geri alınamaz).')]
#[Signature('plugin:uninstall {slug} {--delete-files : Kurulu (storage) eklentinin dosyalarını da sil} {--force : Onay sorma}')]
class PluginUninstallCommand extends Command
{
    public function handle(UninstallPluginAction $uninstall): int
    {
        $slug = (string) $this->argument('slug');
        if (! $this->option('force') && ! $this->confirm("{$slug} eklentisinin tüm verisi silinecek. Devam edilsin mi?")) {
            return self::FAILURE;
        }

        try {
            $uninstall->handle($slug, deleteFiles: (bool) $this->option('delete-files'));
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
        $this->components->info("{$slug} kaldırıldı.");

        return self::SUCCESS;
    }
}
