<?php

declare(strict_types=1);

namespace App\Console\Commands\Store;

use App\Settings\InstallSettings;
use App\Support\Install\Installer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Laravel\Horizon\Horizon;
use Throwable;

/**
 * Çekirdek güncellemesinden sonra her sitede çalışan dağıtım kancası (Forge/Ploi deploy betiği, docs/DEPLOY.md).
 * Bakım moduna almaz: migration'lar geriye uyumlu (genişlet → daralt) yazılır.
 */
#[Description('Dağıtım sonrası: migration, önbellekler, kuyruk işçilerini yenileme ve sürüm kaydı.')]
#[Signature('store:update {--no-optimize : Önbellekleri yeniden oluşturma}')]
class UpdateCommand extends Command
{
    public function handle(Installer $installer): int
    {
        $from = (string) (rescue(fn () => resolve(InstallSettings::class)->core_version, '—', false) ?? '—');
        $this->components->info("Güncelleme: {$from} → ".config('store.core_version'));

        $steps = [
            'Migration' => fn () => Artisan::call('migrate', ['--force' => true]),
            'Önbellekler' => fn () => $this->option('no-optimize') ? Artisan::call('optimize:clear') : Artisan::call('optimize'),
            'Kuyruk işçileri yenileniyor' => fn () => Artisan::call(class_exists(Horizon::class) ? 'horizon:terminate' : 'queue:restart'),
            'Sürüm kaydı' => $installer->markInstalled(...),
        ];

        foreach ($steps as $label => $step) {
            try {
                $this->components->task($label, function () use ($step): bool {
                    $step();

                    return true;
                });
            } catch (Throwable $e) {
                report($e);
                $this->components->error("{$label} başarısız: {$e->getMessage()}");

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
