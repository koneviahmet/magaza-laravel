<?php

declare(strict_types=1);

namespace App\Support\Theme;

use App\Domain\Content\Actions\UpdateThemeRegionsAction;
use App\Domain\Content\Actions\UpdateThemeSettingsAction;
use App\Models\User;
use App\Settings\ThemeSettings;
use App\Support\Packages\PackageArchive;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use ZipArchive;

/**
 * Tema paketleri (Faz 21.9, K-086): zip kurulumu, paketleme, alt tema oluşturma, silme, ayar dışa/içe aktarma.
 * Kurulu temalar `storage/app/themes` altında (dağıtımda kaybolmaz). Çekirdek temalar (themes/) değiştirilemez/silinemez.
 */
final readonly class ThemePackages
{
    private const array EXTENSIONS = ['json', 'css', 'js', 'woff', 'woff2', 'png', 'jpg', 'jpeg', 'webp', 'md', 'txt'];

    public function __construct(private ThemeManager $themes) {}

    /**
     * Zip paketini doğrular ve kurar. Hata: InvalidArgumentException (mesaj kullanıcıya gösterilebilir).
     */
    public function install(string $zipPath, bool $overwrite = false): Theme
    {
        $package = PackageArchive::extract($zipPath, 'theme.json', $this->allowedFile(...), '(svg ve php — theme.php dışında — kabul edilmez)');
        try {
            $theme = resolve(ThemeRepository::class)->inspect($package->dir);
            $this->assertInstallable($theme, $package->dir, $overwrite);
            $package->moveTo($this->installedRoot().'/'.$package->slug);
        } catch (InvalidThemeManifest $e) {
            throw new InvalidArgumentException('theme.json geçersiz: '.$e->getMessage(), previous: $e);
        } finally {
            $package->cleanup();
        }

        $this->refresh();

        return $this->themes->repository()->find($package->slug) ?? throw new InvalidArgumentException('Tema kuruldu ama yüklenemedi.');
    }

    /** Temayı zip'e paketler (dağıtım/yedek). Döndürür: zip yolu. */
    public function package(string $slug, ?string $target = null): string
    {
        $theme = $this->themes->repository()->find($slug) ?? throw new InvalidArgumentException("Tema yok: {$slug}");
        $target ??= storage_path("app/theme-packages/{$slug}-{$theme->version}.zip");
        File::ensureDirectoryExists(dirname($target));

        $zip = new ZipArchive;
        $zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach (File::allFiles($theme->path) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            if (! str_starts_with($relative, 'node_modules/')) {
                $zip->addFile($file->getPathname(), $slug.'/'.$relative);
            }
        }
        $zip->close();

        return $target;
    }

    /** Panelden alt tema: storage/app/themes/{slug} içinde theme.json (parent) + boş görünüm/blok klasörleri. */
    public function createChild(string $parent, string $name, string $slug): Theme
    {
        if (! preg_match('/^[a-z][a-z0-9-]{1,31}$/', $slug)) {
            throw new InvalidArgumentException('Tema kodu: küçük harf, rakam, tire (2–32).');
        }
        if (! $this->themes->repository()->find($parent) instanceof Theme) {
            throw new InvalidArgumentException("Üst tema yok: {$parent}");
        }
        if ($this->themes->repository()->find($slug) instanceof Theme) {
            throw new InvalidArgumentException("Bu kodla bir tema zaten var: {$slug}");
        }

        $dir = $this->installedRoot().'/'.$slug;
        File::ensureDirectoryExists($dir.'/views', 0755);
        File::ensureDirectoryExists($dir.'/blocks', 0755);
        File::put($dir.'/theme.json', (string) json_encode([
            'name' => mb_substr(strip_tags($name), 0, 60) ?: $slug,
            'slug' => $slug,
            'version' => '1.0.0',
            'parent' => $parent,
            'description' => "{$parent} temasından türetildi. Görünümleri views/ altına kopyalayıp düzenleyin.",
            'requires' => ['core' => '^'.preg_replace('/-.*$/', '', (string) config('store.core_version'))],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        File::put($dir.'/README.md', "# {$name}\n\nAlt tema (üst: {$parent}). Ayrıntı: docs/THEMES.md\n");

        // Ayarlar üst temadan kopyalanır.
        $settings = resolve(ThemeSettings::class);
        $settings->values = [...$settings->values, $slug => $settings->values[$parent] ?? []];
        $settings->regions = [...$settings->regions, $slug => $settings->regions[$parent] ?? []];
        $settings->save();

        $this->refresh();

        return $this->themes->repository()->find($slug) ?? throw new InvalidArgumentException('Alt tema oluşturulamadı.');
    }

    public function delete(string $slug): void
    {
        $theme = $this->themes->repository()->find($slug) ?? throw new InvalidArgumentException("Tema yok: {$slug}");
        if (! $theme->installed) {
            throw new InvalidArgumentException('Çekirdek temalar silinemez.');
        }
        if ($this->themes->active()->slug === $slug || resolve(ThemeSettings::class)->active === $slug) {
            throw new InvalidArgumentException('Etkin tema silinemez; önce başka bir temayı etkinleştirin.');
        }
        foreach ($this->themes->repository()->all() as $other) {
            if ($other->parent === $slug) {
                throw new InvalidArgumentException("Bu tema {$other->name} temasının üst temasıdır.");
            }
        }

        File::deleteDirectory($theme->path);
        $this->refresh();
    }

    /** @return array{theme: string, version: string, values: array<string, mixed>, regions: array<string, mixed>} */
    public function exportSettings(string $slug): array
    {
        $theme = $this->themes->repository()->find($slug) ?? throw new InvalidArgumentException("Tema yok: {$slug}");
        $settings = resolve(ThemeSettings::class);

        return ['theme' => $slug, 'version' => $theme->version, 'values' => $settings->values[$slug] ?? [], 'regions' => $settings->regions[$slug] ?? []];
    }

    /** @param array<string, mixed> $data exportSettings çıktısı (güvenilmeyen girdi; Action'lardan geçer) */
    public function importSettings(string $slug, array $data, ?User $user = null): void
    {
        resolve(UpdateThemeSettingsAction::class)->handle($slug, (array) ($data['values'] ?? []), null, $user);
        foreach ((array) ($data['regions'] ?? []) as $region => $blocks) {
            if (array_key_exists((string) $region, $this->themes->regions())) {
                resolve(UpdateThemeRegionsAction::class)->handle($slug, (string) $region, array_values(array_filter((array) $blocks, is_array(...))), $user);
            }
        }
    }

    public function installedRoot(): string
    {
        return $this->themes->repository()->installedRoot() ?? storage_path('app/themes');
    }

    private function allowedFile(string $name): bool
    {
        if (str_ends_with($name, '.blade.php') || basename($name) === 'theme.php') {
            return true;
        }

        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    private function assertInstallable(Theme $theme, string $dir, bool $overwrite): void
    {
        if (is_dir(base_path('themes/'.$theme->slug))) {
            throw new InvalidArgumentException("\"{$theme->slug}\" çekirdek bir temanın kodu; başka bir kod kullanın.");
        }
        $existing = $this->themes->repository()->find($theme->slug);
        if ($existing instanceof Theme && ! $overwrite) {
            throw new InvalidArgumentException("\"{$theme->slug}\" zaten kurulu. Güncellemek için üzerine yazmayı seçin.");
        }
        if ($theme->parent !== null && ! $this->themes->repository()->find($theme->parent) instanceof Theme) {
            throw new InvalidArgumentException("Üst tema bulunamadı: {$theme->parent}");
        }
        PackageArchive::assertCore($theme->requiresCore(), 'Tema');

        $violations = (new ThemeCodeScanner)->scanDirectory($dir);
        if ($violations !== []) {
            $first = array_slice($violations, 0, 5);
            throw new InvalidArgumentException('Tema yasak kod içeriyor (K-085): '.implode('; ', array_map(fn (array $v): string => "{$v['file']}:{$v['line']} {$v['rule']}", $first)));
        }
    }

    private function refresh(): void
    {
        $this->themes->refresh();
        $this->themes->repository()->flush();
    }
}
