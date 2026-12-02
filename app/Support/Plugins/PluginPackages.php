<?php

declare(strict_types=1);

namespace App\Support\Plugins;

use App\Support\Packages\PackageArchive;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use ZipArchive;

/**
 * Eklenti paketleri (Faz 22.5, K-092): zip kurulumu `storage/app/plugins`'e, paketleme, kurulu eklentiyi silme.
 * Zip yükleme sunucuya kod dağıtmaktır: panelde `PLUGINS_ALLOW_UPLOAD=true` + Süper Admin (CLI'da `plugin:install`).
 */
final readonly class PluginPackages
{
    private const array EXTENSIONS = ['php', 'json', 'css', 'js', 'woff', 'woff2', 'png', 'jpg', 'jpeg', 'webp', 'md', 'txt'];

    public function __construct(private PluginManager $plugins, private PluginMigrator $migrator) {}

    public function install(string $zipPath, bool $overwrite = false): PluginManifest
    {
        $package = PackageArchive::extract($zipPath, 'plugin.json', $this->allowedFile(...), '(svg, phar, sunucu yapılandırması ve gizli dosyalar kabul edilmez)');
        try {
            $manifest = $this->plugins->repository()->inspect($package->dir);
            $this->assertInstallable($manifest, $overwrite);
            $problems = resolve(PluginValidator::class)->validate($manifest);
            if ($problems !== []) {
                throw new InvalidArgumentException('Eklenti kurallara uymuyor: '.implode(' ', array_slice($problems, 0, 3)));
            }
            $package->moveTo($this->plugins->repository()->installedRoot().'/'.$package->slug);
        } catch (InvalidPluginManifest $e) {
            throw new InvalidArgumentException('plugin.json geçersiz: '.$e->getMessage(), previous: $e);
        } finally {
            $package->cleanup();
        }

        $this->plugins->repository()->flush();
        $installed = $this->plugins->repository()->find($package->slug) ?? throw new InvalidArgumentException('Eklenti kuruldu ama yüklenemedi.');

        // Etkin eklenti güncellendiyse yeni migration'lar hemen çalışır (kod bir sonraki istekte devrede).
        if ($this->plugins->isActive($installed->slug)) {
            $this->migrator->migrate($installed);
        }

        return $installed;
    }

    public function package(string $slug, ?string $target = null): string
    {
        $manifest = $this->plugins->repository()->find($slug) ?? throw new InvalidArgumentException("Eklenti yok: {$slug}");
        $target ??= storage_path("app/plugin-packages/{$slug}-{$manifest->version}.zip");
        File::ensureDirectoryExists(dirname($target));

        $zip = new ZipArchive;
        $zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach (File::allFiles($manifest->path) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            if (! str_starts_with($relative, 'node_modules/') && $this->allowedFile($relative)) {
                $zip->addFile($file->getPathname(), $slug.'/'.$relative);
            }
        }
        $zip->close();

        return $target;
    }

    private function assertInstallable(PluginManifest $manifest, bool $overwrite): void
    {
        if (is_dir($this->plugins->repository()->root().'/'.$manifest->slug)) {
            throw new InvalidArgumentException("\"{$manifest->slug}\" depo içi bir eklentinin kodu; başka bir kod kullanın.");
        }
        if ($this->plugins->repository()->find($manifest->slug) instanceof PluginManifest && ! $overwrite) {
            throw new InvalidArgumentException("\"{$manifest->slug}\" zaten kurulu. Güncellemek için üzerine yazmayı seçin.");
        }
        PackageArchive::assertCore($manifest->requiresCore, 'Eklenti');
    }

    private function allowedFile(string $name): bool
    {
        $base = strtolower(basename($name));
        if (in_array($base, ['.htaccess', 'web.config', '.user.ini', 'php.ini'], true) || str_ends_with($base, '.phar')) {
            return false;
        }

        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }
}
