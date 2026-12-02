<?php

declare(strict_types=1);

namespace App\Support\Packages;

use Closure;
use Composer\Semver\Semver;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;
use ZipArchive;

/**
 * Tema ve eklenti zip paketlerinin ortak güvenlik hattı (Faz 21.9, 22.5).
 *
 * Reddedilen: yol geçişi (`..`), mutlak yol, ters bölü, gizli dosya/klasör, sembolik bağlantı, izinsiz uzantı,
 * dosya sayısı/boyut sınırı aşımı, kökte (ya da tek üst klasörde) manifest olmaması, geçersiz slug.
 * Paket geçici klasöre açılır; çağıran doğrulayıp `File::moveDirectory` ile yerine taşır, ardından `cleanup()`.
 */
final readonly class PackageArchive
{
    public const int MAX_BYTES = 20 * 1024 * 1024;

    public const int MAX_UNCOMPRESSED = 60 * 1024 * 1024;

    public const int MAX_FILES = 2000;

    private function __construct(public string $dir, public string $slug, private string $work) {}

    /**
     * @param  Closure(string): bool  $allowed  dosya adı (paket içi yol) izinli mi
     * @param  string  $typeHint  izinsiz dosya hatasına eklenen açıklama
     */
    public static function extract(string $zipPath, string $manifest, Closure $allowed, string $typeHint = ''): self
    {
        if (! is_file($zipPath) || filesize($zipPath) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Paket bulunamadı ya da 20 MB sınırını aşıyor.');
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CHECKCONS) !== true) {
            throw new InvalidArgumentException('Zip dosyası bozuk.');
        }

        $work = storage_path('app/package-upload/'.Str::random(16));
        $open = true;
        try {
            [$prefix, $slug] = self::inspect($zip, $manifest, $allowed, $typeHint);

            File::ensureDirectoryExists($work.'/'.$slug, 0755);
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (str_ends_with($name, '/') || ($prefix !== '' && ! str_starts_with($name, $prefix))) {
                    continue;
                }
                $target = $work.'/'.$slug.'/'.substr($name, strlen($prefix));
                File::ensureDirectoryExists(dirname($target), 0755);
                $stream = $zip->getStream($name);
                if ($stream === false) {
                    throw new InvalidArgumentException("Okunamadı: {$name}");
                }
                file_put_contents($target, $stream);
                fclose($stream);
            }
            $zip->close();
            $open = false;
        } catch (Throwable $e) {
            File::deleteDirectory($work);

            throw $e;
        } finally {
            if ($open) {
                $zip->close();
            }
        }

        return new self($work.'/'.$slug, $slug, $work);
    }

    public function cleanup(): void
    {
        File::deleteDirectory($this->work);
    }

    /** Hedefe taşır (varsa önce siler). */
    public function moveTo(string $destination): void
    {
        File::ensureDirectoryExists(dirname($destination), 0755);
        if (is_dir($destination)) {
            File::deleteDirectory($destination);
        }
        File::moveDirectory($this->dir, $destination);
    }

    /** `requires.core` kısıtı (Composer semver). Uymuyorsa kullanıcıya gösterilebilir hata. */
    public static function assertCore(?string $constraint, string $what): void
    {
        if ($constraint === null) {
            return;
        }

        $core = (string) preg_replace('/-.*$/', '', (string) config('store.core_version'));
        try {
            $ok = Semver::satisfies($core, $constraint);
        } catch (Throwable) {
            $ok = false;
        }
        if (! $ok) {
            throw new InvalidArgumentException("{$what} çekirdek {$constraint} istiyor; bu kurulum {$core}.");
        }
    }

    public static function satisfies(string $version, string $constraint): bool
    {
        try {
            return Semver::satisfies($version, $constraint);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  Closure(string): bool  $allowed
     * @return array{0: string, 1: string} kök önek ve slug
     */
    private static function inspect(ZipArchive $zip, string $manifest, Closure $allowed, string $typeHint): array
    {
        if ($zip->numFiles === 0 || $zip->numFiles > self::MAX_FILES) {
            throw new InvalidArgumentException('Pakette 1–'.self::MAX_FILES.' dosya olmalı.');
        }

        $total = 0;
        $manifests = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = (string) ($stat['name'] ?? '');
            $total += (int) ($stat['size'] ?? 0);

            if ($name === '' || str_contains($name, '..') || str_contains($name, '\\') || str_starts_with($name, '/') || preg_match('#(^|/)\.#', $name)) {
                throw new InvalidArgumentException("Güvensiz dosya yolu: {$name}");
            }
            if ($zip->getExternalAttributesIndex($i, $os, $attr) && $os === ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) {
                throw new InvalidArgumentException("Sembolik bağlantı içeremez: {$name}");
            }
            if (str_ends_with($name, '/')) {
                continue;
            }
            if (! $allowed($name)) {
                throw new InvalidArgumentException(trim("İzin verilmeyen dosya türü: {$name} {$typeHint}"));
            }
            if (basename($name) === $manifest) {
                $manifests[] = $name;
            }
        }
        if ($total > self::MAX_UNCOMPRESSED) {
            throw new InvalidArgumentException('Açılmış boyut 60 MB sınırını aşıyor.');
        }

        $rootManifest = in_array($manifest, $manifests, true) ? $manifest : (count($manifests) === 1 && substr_count($manifests[0], '/') === 1 ? $manifests[0] : null);
        if ($rootManifest === null) {
            throw new InvalidArgumentException("Paketin kökünde (ya da tek üst klasörde) {$manifest} olmalı.");
        }
        $prefix = $rootManifest === $manifest ? '' : dirname($rootManifest).'/';

        $json = json_decode((string) $zip->getFromName($rootManifest), true);
        $slug = is_array($json) ? (string) ($json['slug'] ?? '') : '';
        if (! preg_match('/^[a-z][a-z0-9-]{1,31}$/', $slug)) {
            throw new InvalidArgumentException("{$manifest} içinde geçerli bir \"slug\" yok.");
        }

        return [$prefix, $slug];
    }
}
