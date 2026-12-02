<?php

declare(strict_types=1);

namespace App\Support\Theme;

/**
 * Keşfedilmiş tema (theme.json). Değişmez.
 */
final readonly class Theme
{
    /**
     * @param  array<string, mixed>  $manifest
     */
    public function __construct(
        public string $slug,
        public string $name,
        public string $version,
        public ?string $parent,
        public string $path,
        public array $manifest,
        public bool $installed = false,
    ) {}

    /**
     * Kurulu (zip) temanın önceden derlenmiş CSS'i (theme.json "assets": {"dist": "dist/theme.css"}). Çekirdek temalar Vite kullanır.
     */
    public function distCss(): ?string
    {
        $dist = $this->manifest['assets']['dist'] ?? null;

        return is_string($dist) && preg_match('#^[a-z0-9/_.-]+\.css$#', $dist) && ! str_contains($dist, '..') && is_file($this->path.'/'.$dist) ? $dist : null;
    }

    /** theme.json "requires": {"core": "^1.0"} */
    public function requiresCore(): ?string
    {
        $c = $this->manifest['requires']['core'] ?? null;

        return is_string($c) ? $c : null;
    }

    public function description(): string
    {
        return (string) ($this->manifest['description'] ?? '');
    }

    /** @return array<string, array<string, mixed>> group => ['label' => ..., 'fields' => [...]] */
    public function settingGroups(): array
    {
        return (array) ($this->manifest['settings'] ?? []);
    }

    /** @return list<string> */
    public function homeSections(): array
    {
        return array_values((array) ($this->manifest['sections']['home'] ?? []));
    }

    /** @return list<array{type: string, settings: array<string, mixed>}> */
    public function defaultHomeLayout(): array
    {
        return array_values((array) ($this->manifest['default_layout']['home'] ?? []));
    }

    /** @return list<string> */
    public function fonts(): array
    {
        return array_values(array_map(fn (array $f): string => (string) $f['family'], (array) ($this->manifest['fonts'] ?? [])));
    }

    /** Vite girişi (proje köküne göre), yoksa null. Kurulu temalarda Vite yok. */
    public function cssEntry(): ?string
    {
        if ($this->installed) {
            return null;
        }

        $css = $this->manifest['assets']['css'] ?? null;

        return is_string($css) ? "themes/{$this->slug}/{$css}" : null;
    }

    /** @return array<string, string> theme.json "templates": {"page": {"landing": "Açılış sayfası"}} */
    public function templates(string $type): array
    {
        return array_map(strval(...), (array) ($this->manifest['templates'][$type] ?? []));
    }

    /** @return array<string, string> theme.json "menus": {"primary": "Ana menü"} */
    public function menuLocations(): array
    {
        return array_map(strval(...), (array) ($this->manifest['menus'] ?? []));
    }

    public function screenshotPath(): ?string
    {
        $file = $this->manifest['screenshot'] ?? null;

        return is_string($file) && is_file("{$this->path}/{$file}") ? "{$this->path}/{$file}" : null;
    }
}
