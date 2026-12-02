<?php

declare(strict_types=1);

namespace App\Support\Plugins;

use Illuminate\Support\Facades\Log;

/**
 * Eklenti keşfi (Faz 22.1): depo içi `plugins/` (dağıtımla gelir) + kurulanlar `storage/app/plugins` (dağıtımda kaybolmaz).
 * Aynı kod iki yerde varsa depo içi kazanır. Geçersiz manifest siteyi düşürmez: listede "geçersiz" olarak görünür.
 */
final class PluginRepository
{
    /** @var array<string, PluginManifest>|null */
    private ?array $plugins = null;

    /** @var array<string, string> kod → hata */
    private array $invalid = [];

    public function __construct(private readonly string $root, private readonly ?string $installedRoot = null) {}

    public function root(): string
    {
        return $this->root;
    }

    public function installedRoot(): string
    {
        return $this->installedRoot ?? storage_path('app/plugins');
    }

    /** @return array<string, PluginManifest> */
    public function all(): array
    {
        if ($this->plugins !== null) {
            return $this->plugins;
        }

        $found = [];
        $this->invalid = [];
        $files = [
            ...array_map(fn (string $f): array => [$f, false], glob($this->root.'/*/plugin.json') ?: []),
            ...array_map(fn (string $f): array => [$f, true], glob($this->installedRoot().'/*/plugin.json') ?: []),
        ];

        foreach ($files as [$file, $installed]) {
            $dir = dirname($file);
            if (isset($found[basename($dir)])) {
                continue;
            }

            try {
                $found[basename($dir)] = $this->inspect($dir, $installed);
            } catch (InvalidPluginManifest $e) {
                $this->invalid[basename($dir)] = $e->getMessage();
                Log::warning('Geçersiz eklenti atlandı', ['plugin' => basename($dir), 'error' => $e->getMessage()]);
            }
        }
        ksort($found);

        return $this->plugins = $found;
    }

    public function find(?string $slug): ?PluginManifest
    {
        return $slug === null ? null : ($this->all()[$slug] ?? null);
    }

    /** @return array<string, string> */
    public function invalid(): array
    {
        $this->all();

        return $this->invalid;
    }

    public function inspect(string $dir, bool $installed = true): PluginManifest
    {
        $json = json_decode((string) @file_get_contents($dir.'/plugin.json'), true);
        if (! is_array($json)) {
            throw InvalidPluginManifest::because(basename($dir), 'plugin.json okunamadı ya da geçersiz JSON.');
        }

        /** @var array<string, mixed> $json */
        return PluginManifest::fromArray($dir, $json, $installed);
    }

    public function flush(): void
    {
        $this->plugins = null;
    }
}
