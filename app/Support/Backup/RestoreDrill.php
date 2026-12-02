<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Spatie\Backup\BackupDestination\Backup;
use Spatie\Backup\BackupDestination\BackupDestination;
use ZipArchive;

/**
 * Yedek geri yükleme tatbikatı (docs/RUNBOOK-RESTORE.md).
 *
 * 1. En yeni yedeği hedef diskten indirir (uzak disk dâhil) ve yaşını ölçer (RPO).
 * 2. Arşivi şifresiyle açar, bütünlüğünü ve veritabanı dökümünü doğrular.
 * 3. İsteğe bağlı: dökümü BOŞ "restore_drill" veritabanına yükler, kritik tabloları sayar, sonra tabloları siler.
 * Sonuç önbelleğe yazılır; store:doctor son tatbikatın tarihini denetler.
 */
final class RestoreDrill
{
    public const string LAST_RESULT = 'backup:last-restore-drill';

    public const array CRITICAL_TABLES = ['orders', 'order_items', 'payments', 'customers', 'products', 'product_variants', 'legal_document_versions', 'consent_records', 'settings'];

    /**
     * @return array{ok: bool, backup: string, disk: string, age_hours: float, size_mb: float, files: int, dump: string, imported: bool, tables: array<string, int>, duration_s: float, at: string}
     */
    public function run(?string $disk = null, bool $import = false): array
    {
        $started = microtime(true);
        $disk ??= (string) (config('backup.backup.destination.disks')[0] ?? 'backups');
        $backup = $this->newest($disk);
        $work = storage_path('app/restore-drill/'.bin2hex(random_bytes(6)));
        File::ensureDirectoryExists($work, 0700);

        try {
            $zipPath = $work.'/backup.zip';
            $stream = $backup->stream();
            file_put_contents($zipPath, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            $files = $this->extract($zipPath, $work.'/extracted');
            $dump = $this->findDump($work.'/extracted');
            $this->assertDumpLooksComplete($dump);

            $tables = $import ? $this->importAndCount($dump) : [];

            $result = [
                'ok' => true,
                'backup' => basename($backup->path()),
                'disk' => $disk,
                'age_hours' => round($backup->date()->diffInMinutes(now(), true) / 60, 1),
                'size_mb' => round($backup->sizeInBytes() / 1_048_576, 2),
                'files' => $files,
                'dump' => basename($dump),
                'imported' => $import,
                'tables' => $tables,
                'duration_s' => round(microtime(true) - $started, 1),
                'at' => now()->toIso8601String(),
            ];

            Cache::forever(self::LAST_RESULT, $result);

            return $result;
        } finally {
            File::deleteDirectory($work); // çözülmüş kişisel veri diskte bırakılmaz
        }
    }

    private function newest(string $disk): Backup
    {
        $destination = BackupDestination::create($disk, (string) config('backup.backup.name'));

        if (! $destination->isReachable()) {
            throw new RuntimeException("Yedek diskine ulaşılamıyor: {$disk}");
        }

        return $destination->newestBackup() ?? throw new RuntimeException("{$disk} diskinde yedek yok (backup:run çalıştı mı?).");
    }

    private function extract(string $zipPath, string $target): int
    {
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('Arşiv bozuk veya açılamadı.');
        }

        try {
            $password = config('backup.backup.password');
            if (filled($password)) {
                $zip->setPassword((string) $password);
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (str_contains($name, '..') || str_starts_with($name, '/')) {
                    throw new RuntimeException("Arşivde güvensiz yol: {$name}");
                }
            }

            if (! $zip->extractTo($target)) {
                throw new RuntimeException('Arşiv çözülemedi (BACKUP_ARCHIVE_PASSWORD doğru mu?).');
            }

            return $zip->numFiles;
        } finally {
            $zip->close();
        }
    }

    private function findDump(string $dir): string
    {
        $dumps = [...(glob($dir.'/db-dumps/*.sql') ?: []), ...(glob($dir.'/db-dumps/*.sql.gz') ?: [])];

        if ($dumps === []) {
            throw new RuntimeException('Arşivde veritabanı dökümü yok.');
        }

        $dump = $dumps[0];

        if (str_ends_with($dump, '.gz')) {
            $plain = substr($dump, 0, -3);
            $in = gzopen($dump, 'rb');
            $out = fopen($plain, 'wb');
            if ($in === false || $out === false) {
                throw new RuntimeException('Sıkıştırılmış döküm açılamadı.');
            }
            while (! gzeof($in)) {
                fwrite($out, (string) gzread($in, 1_048_576));
            }
            gzclose($in);
            fclose($out);
            $dump = $plain;
        }

        return $dump;
    }

    private function assertDumpLooksComplete(string $dump): void
    {
        $handle = fopen($dump, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Döküm okunamadı.');
        }

        $found = [];
        while (($line = fgets($handle)) !== false) {
            if (preg_match('/^CREATE TABLE `([^`]+)`/', $line, $m)) {
                $found[$m[1]] = true;
            }
        }
        fclose($handle);

        $missing = array_values(array_diff(self::CRITICAL_TABLES, array_keys($found)));
        if ($missing !== []) {
            throw new RuntimeException('Dökümde eksik tablo: '.implode(', ', $missing));
        }
    }

    /** @return array<string, int> */
    private function importAndCount(string $dump): array
    {
        $config = (array) config('database.connections.restore_drill');
        $database = (string) ($config['database'] ?? '');

        if ($database === '') {
            throw new RuntimeException('DRILL_DB_DATABASE tanımlı değil (boş, ayrı bir veritabanı gerekir).');
        }
        if ($database === config('database.connections.'.config('database.default').'.database')) {
            throw new RuntimeException('Tatbikat veritabanı uygulama veritabanıyla aynı olamaz.');
        }

        $connection = DB::connection('restore_drill');
        $schema = $connection->getSchemaBuilder();

        if ($schema->getTableListing() !== []) {
            throw new RuntimeException("Tatbikat veritabanı boş değil: {$database}");
        }

        try {
            $result = Process::timeout(3600)
                ->env(['MYSQL_PWD' => (string) ($config['password'] ?? '')]) // parola komut satırında görünmez
                ->input(fopen($dump, 'rb'))
                ->run(['mysql', '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'], '--default-character-set=utf8mb4', $database]);

            if ($result->failed()) {
                throw new RuntimeException('Döküm yüklenemedi: '.mb_substr($result->errorOutput(), 0, 300));
            }

            $counts = [];
            foreach (self::CRITICAL_TABLES as $table) {
                $counts[$table] = (int) $connection->table($table)->count();
            }

            return $counts;
        } finally {
            $schema->dropAllTables();
            DB::purge('restore_drill');
        }
    }
}
