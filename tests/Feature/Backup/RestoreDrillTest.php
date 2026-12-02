<?php

declare(strict_types=1);

use App\Support\Backup\RestoreDrill;
use App\Support\Install\Doctor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

function fakeBackup(?string $password, array $tables = RestoreDrill::CRITICAL_TABLES): void
{
    config(['backup.backup.name' => 'tatbikat', 'backup.backup.destination.disks' => ['backups']]);
    $disk = Storage::fake('backups');

    $sql = implode("\n", array_map(fn (string $t): string => "CREATE TABLE `{$t}` (`id` bigint);", $tables));
    $zipPath = tempnam(sys_get_temp_dir(), 'bk');
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('db-dumps/mysql-tesbih.sql', $sql);
    if ($password !== null) {
        $zip->setEncryptionName('db-dumps/mysql-tesbih.sql', ZipArchive::EM_AES_256, $password);
    }
    $zip->close();

    $disk->put('tatbikat/2026-12-01-01-30-00.zip', file_get_contents($zipPath));
    File::delete($zipPath);
}

it('downloads, decrypts and verifies the newest backup and records the result', function (): void {
    fakeBackup('gizli-parola');
    config(['backup.backup.password' => 'gizli-parola']);

    $this->artisan('store:restore-drill')->expectsOutputToContain('Tatbikat başarılı')->assertSuccessful();

    expect(Cache::get(RestoreDrill::LAST_RESULT))->toMatchArray(['ok' => true, 'dump' => 'mysql-tesbih.sql', 'imported' => false])
        ->and(glob(storage_path('app/restore-drill/*')) ?: [])->toBe([]); // çözülmüş veri silindi

    $check = collect(resolve(Doctor::class)->run())->firstWhere('check', 'Geri yükleme tatbikatı');
    expect($check['status'])->toBe(Doctor::OK);
});

it('fails on a wrong archive password', function (): void {
    fakeBackup('dogru-parola');
    config(['backup.backup.password' => 'yanlis-parola']);

    $this->artisan('store:restore-drill')->expectsOutputToContain('Tatbikat başarısız')->assertFailed();
    expect(Cache::get(RestoreDrill::LAST_RESULT))->toBeNull();
});

it('fails when the dump misses critical tables or there is no backup', function (): void {
    fakeBackup(null, ['orders', 'products']);
    $this->artisan('store:restore-drill')->expectsOutputToContain('Dökümde eksik tablo')->assertFailed();

    Storage::fake('backups');
    $this->artisan('store:restore-drill')->expectsOutputToContain('yedek yok')->assertFailed();
});

it('refuses to import into the application database', function (): void {
    fakeBackup(null);
    config(['database.connections.restore_drill.database' => config('database.connections.'.config('database.default').'.database')]);

    $this->artisan('store:restore-drill', ['--import' => true])->expectsOutputToContain('aynı olamaz')->assertFailed();
});

it('warns in doctor when no drill was run', function (): void {
    $check = collect(resolve(Doctor::class)->run())->firstWhere('check', 'Geri yükleme tatbikatı');
    expect($check['status'])->toBe(Doctor::WARN);
});
