<?php

declare(strict_types=1);

namespace App\Console\Commands\Store;

use App\Support\Backup\RestoreDrill;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

#[Description('Yedek geri yükleme tatbikatı: en yeni yedeği indirir, şifresini çözer, dökümü doğrular (--import ile boş veritabanına yükler).')]
#[Signature('store:restore-drill
    {--disk= : Yedek diski (varsayılan BACKUP_DISKS ilk değeri)}
    {--import : Dökümü DRILL_DB_DATABASE veritabanına yükle, say ve temizle}')]
class RestoreDrillCommand extends Command
{
    public function handle(RestoreDrill $drill): int
    {
        try {
            $r = $drill->run($this->option('disk') ?: null, (bool) $this->option('import'));
        } catch (Throwable $e) {
            report($e);
            $this->components->error('Tatbikat başarısız: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Yedek', "{$r['backup']} ({$r['disk']})");
        $this->components->twoColumnDetail('Yaş (RPO)', "{$r['age_hours']} saat");
        $this->components->twoColumnDetail('Boyut / dosya', "{$r['size_mb']} MB / {$r['files']} dosya");
        $this->components->twoColumnDetail('Veritabanı dökümü', $r['dump']);
        foreach ($r['tables'] as $table => $count) {
            $live = rescue(fn (): int => DB::table($table)->count(), null, false);
            $this->components->twoColumnDetail("  {$table}", $count.' satır'.($live !== null ? " (şu an: {$live})" : ''));
        }
        $this->components->twoColumnDetail('Süre', "{$r['duration_s']} sn");
        $this->components->info($r['imported'] ? 'Tatbikat başarılı (yükleme dâhil).' : 'Tatbikat başarılı (arşiv ve döküm doğrulandı; tam yükleme için --import).');

        if ($r['age_hours'] > 26) {
            $this->components->warn('En yeni yedek 26 saatten eski — backup:run zamanlanmış görevini kontrol edin.');
        }

        return self::SUCCESS;
    }
}
