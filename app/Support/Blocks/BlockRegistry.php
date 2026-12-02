<?php

declare(strict_types=1);

namespace App\Support\Blocks;

use App\Support\Plugins\PluginManager;
use App\Support\Theme\ThemeManager;
use Illuminate\Support\Facades\File;

/** Blok türleri: çekirdek → etkin eklentiler → etkin tema zinciri (sonraki aynı türü ezer). */
final class BlockRegistry
{
    /** @var array<string, array<string, BlockDefinition>> tema|eklentiler → tür → tanım (istek içi önbellek) */
    private array $cache = [];

    public function __construct(private readonly ThemeManager $themes) {}

    /** @return array<string, BlockDefinition> */
    public function all(): array
    {
        $plugins = resolve(PluginManager::class)->loaded();
        $key = $this->themes->active()->slug.'|'.implode(',', array_keys($plugins));

        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $blocks = $this->discover(resource_path('blocks'), 'core');
        foreach ($plugins as $plugin) {
            $blocks = [...$blocks, ...$this->discover($plugin->manifest()->path.'/blocks', 'plugin:'.$plugin->manifest()->slug)];
        }
        foreach (array_reverse($this->themes->chain()) as $theme) {
            $blocks = [...$blocks, ...$this->discover($theme->path.'/blocks', 'theme:'.$theme->slug)];
        }
        ksort($blocks);

        return $this->cache[$key] = $blocks;
    }

    public function get(string $type): ?BlockDefinition
    {
        return $this->all()[$type] ?? null;
    }

    /** @return array<string, BlockDefinition> bir bölgeye eklenebilenler */
    public function forRegion(string $region, bool $superAdmin = false): array
    {
        return array_filter($this->all(), fn (BlockDefinition $b): bool => $b->allowedIn($region) && ($superAdmin || ! $b->superAdminOnly));
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    /** @return array<string, BlockDefinition> */
    private function discover(string $root, string $source): array
    {
        $found = [];
        if (! is_dir($root)) {
            return $found;
        }

        foreach (File::directories($root) as $dir) {
            $type = basename($dir);
            $json = json_decode((string) @file_get_contents($dir.'/block.json'), true);
            if (preg_match('/^[a-z][a-z0-9-]{1,40}$/', $type) && is_array($json) && is_file($dir.'/view.blade.php')) {
                $found[$type] = BlockDefinition::fromJson($type, $json, $dir, $source);
            }
        }

        return $found;
    }
}
