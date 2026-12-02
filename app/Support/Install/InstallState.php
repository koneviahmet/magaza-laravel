<?php

declare(strict_types=1);

namespace App\Support\Install;

use Illuminate\Support\Facades\File;

/**
 * Web kurulumcusunun durumu (Faz 20, K-087). Dosya tabanlıdır: veritabanı henüz yokken de çalışır.
 *
 * - Belirteç: `store:install-token` bir kez gösterir; diskte yalnızca SHA-256 özeti (0600) durur. Alternatif `INSTALL_TOKEN`.
 * - Kilit: kurulum bitince `installed.lock`; kurulu sitede (kilit ya da kurulum kaydı) tüm kurulum yolları 404.
 * - İlerleme: tamamlanan adımlar `progress.json` (yarıda kalan kurulum devam eder). Gizli değer yazılmaz.
 */
final class InstallState
{
    public static function dir(): string
    {
        $dir = config('store.install_state_dir');

        return is_string($dir) && $dir !== '' ? $dir : storage_path('app/install');
    }

    /** Kurulumun yazdığı .env (testlerde geçici kopya). */
    public static function envFile(): string
    {
        $file = config('store.install_env_file');

        return is_string($file) && $file !== '' ? $file : base_path('.env');
    }

    public static function isInstalled(): bool
    {
        return is_file(self::dir().'/installed.lock') || Installer::isInstalled();
    }

    /** Kurulumcu erişilebilir mi: kurulu değil ve bir belirteç tanımlı. */
    public static function isOpen(): bool
    {
        return ! self::isInstalled() && self::hasToken();
    }

    public static function hasToken(): bool
    {
        return is_file(self::dir().'/token.hash') || filled(self::envToken());
    }

    public static function issueToken(): string
    {
        $token = bin2hex(random_bytes(24));
        File::ensureDirectoryExists(self::dir(), 0700);
        File::put(self::dir().'/token.hash', hash('sha256', $token));
        @chmod(self::dir().'/token.hash', 0600);

        return $token;
    }

    public static function verifyToken(string $token): bool
    {
        $token = trim($token);
        if ($token === '' || strlen($token) > 200) {
            return false;
        }

        $env = self::envToken();
        if (filled($env) && strlen($env) >= 24 && hash_equals($env, $token)) {
            return true;
        }

        $file = self::dir().'/token.hash';

        return is_file($file) && hash_equals(trim((string) file_get_contents($file)), hash('sha256', $token));
    }

    /** Kurulumu kilitler: kilit dosyası yazılır, belirteç ve ilerleme silinir. */
    public static function lock(): void
    {
        File::ensureDirectoryExists(self::dir(), 0700);
        File::put(self::dir().'/installed.lock', now()->toIso8601String()."\n");
        File::delete([self::dir().'/token.hash', self::dir().'/progress.json']);
    }

    /** Yalnızca CLI ve canlı dışı: kilidi kaldırır (yeniden kurulum denemesi). */
    public static function reopen(): void
    {
        File::delete(self::dir().'/installed.lock');
    }

    /** @return array<string, array{status: string, at: string, message: string|null}> */
    public static function progress(): array
    {
        $file = self::dir().'/progress.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];

        return is_array($data) ? $data : [];
    }

    public static function record(string $step, string $status, ?string $message = null): void
    {
        $progress = self::progress();
        $progress[$step] = ['status' => $status, 'at' => now()->toIso8601String(), 'message' => $message !== null ? mb_substr($message, 0, 300) : null];
        File::ensureDirectoryExists(self::dir(), 0700);
        File::put(self::dir().'/progress.json', (string) json_encode($progress, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    public static function resetProgress(): void
    {
        File::delete(self::dir().'/progress.json');
    }

    private static function envToken(): ?string
    {
        $token = config('store.install_token');

        return is_string($token) && $token !== '' ? $token : null;
    }
}
