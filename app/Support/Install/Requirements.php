<?php

declare(strict_types=1);

namespace App\Support\Install;

/**
 * Kurulum öncesi ortam denetimi (veritabanı gerektirmez) — web sihirbazı ve kurulum API'si kullanır.
 * Her madde için düzeltme komutu verilir (kopyalanabilir).
 */
final class Requirements
{
    public const string MIN_PHP = '8.3.0';

    public const array EXTENSIONS = ['intl', 'bcmath', 'gd', 'pdo_mysql', 'mbstring', 'exif', 'sodium', 'fileinfo', 'zip', 'curl', 'openssl'];

    /** @return list<array{key: string, label: string, ok: bool, critical: bool, detail: string, fix: string|null}> */
    public static function check(): array
    {
        $items = [];
        $add = function (string $key, string $label, bool $ok, bool $critical, string $detail, ?string $fix = null) use (&$items): void {
            $items[] = ['key' => $key, 'label' => $label, 'ok' => $ok, 'critical' => $critical, 'detail' => $detail, 'fix' => $ok ? null : $fix];
        };

        $add('php', 'PHP sürümü ≥ '.self::MIN_PHP, version_compare(PHP_VERSION, self::MIN_PHP, '>='), true, PHP_VERSION, 'PHP 8.3+ kurun (deploy/provision-ubuntu.sh)');

        $missing = array_values(array_filter(self::EXTENSIONS, fn (string $e): bool => ! extension_loaded($e)));
        $add('extensions', 'PHP eklentileri', $missing === [], true, $missing === [] ? 'tamam' : 'eksik: '.implode(', ', $missing),
            $missing === [] ? null : 'sudo apt install '.implode(' ', array_map(fn (string $e): string => 'php-'.($e === 'pdo_mysql' ? 'mysql' : $e), $missing)));

        foreach (['storage' => storage_path(), 'bootstrap/cache' => base_path('bootstrap/cache')] as $label => $dir) {
            $add('writable:'.$label, "{$label} yazılabilir", is_writable($dir), true, $dir, "chmod -R ug+rwX {$label}");
        }
        $env = base_path('.env');
        $add('env', '.env yazılabilir', is_file($env) ? is_writable($env) : is_writable(base_path()), false,
            is_file($env) ? '.env' : '.env yok (oluşturulacak)', 'chmod 600 .env && chown www-data .env — ya da değerleri elle yazın');
        $add('build', 'Ön yüz derlemesi', is_file(public_path('build/manifest.json')), true, 'public/build', 'npm ci && npm run build');
        $add('memory', 'Bellek sınırı ≥ 256M', self::bytes(ini_get('memory_limit')) >= 256 * 1024 * 1024 || ini_get('memory_limit') === '-1', false,
            ini_get('memory_limit'), 'php.ini: memory_limit = 512M (deploy/php.ini.example)');
        $add('upload', 'Yükleme sınırı ≥ 8M', self::bytes((string) ini_get('upload_max_filesize')) >= 8 * 1024 * 1024, false,
            (string) ini_get('upload_max_filesize'), 'php.ini: upload_max_filesize = 16M, post_max_size = 20M');
        $https = request()->isSecure();
        $add('https', 'HTTPS', $https || ! app()->isProduction(), false, $https ? 'açık' : 'kapalı', 'Sertifika: certbot --nginx (deploy/provision-ubuntu.sh)');

        return $items;
    }

    /** @param list<array{key: string, label: string, ok: bool, critical: bool, detail: string, fix: string|null}> $items */
    public static function passes(array $items): bool
    {
        foreach ($items as $item) {
            if ($item['critical'] && ! $item['ok']) {
                return false;
            }
        }

        return true;
    }

    private static function bytes(string $value): int
    {
        $value = trim($value);
        $unit = strtolower(substr($value, -1));
        $number = (int) $value;

        return match ($unit) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
