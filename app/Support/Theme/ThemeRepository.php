<?php

declare(strict_types=1);

namespace App\Support\Theme;

use Illuminate\Support\Facades\Log;

/**
 * themes/{slug}/theme.json keşfi ve doğrulaması. Geçersiz tema yerelde istisna,
 * canlıda log + listeden düşürme (site çökmez, Sade'ye düşer).
 */
final class ThemeRepository
{
    private const string SLUG = '/^[a-z][a-z0-9-]{1,31}$/';

    private const array FIELD_TYPES = ['color', 'font', 'select', 'range', 'toggle', 'text'];

    /** @var array<string, Theme>|null */
    private ?array $themes = null;

    /** @param string|null $installedRoot panelden/komutla kurulan temalar (storage/app/themes — dağıtımda kaybolmaz, Faz 21.9) */
    public function __construct(private readonly string $root, private readonly ?string $installedRoot = null) {}

    public function installedRoot(): ?string
    {
        return $this->installedRoot;
    }

    /** Manifesti doğrular ve temayı yükler (zip kurulumu da kullanır). */
    public function inspect(string $dir, bool $installed = true): Theme
    {
        return $this->load(basename($dir), $dir, $dir.'/theme.json', $installed);
    }

    /** @return array<string, Theme> */
    public function all(): array
    {
        if ($this->themes !== null) {
            return $this->themes;
        }

        $found = [];

        $files = array_map(fn (string $f): array => [$f, false], glob($this->root.'/*/theme.json') ?: []);
        if ($this->installedRoot !== null && is_dir($this->installedRoot)) {
            $files = [...$files, ...array_map(fn (string $f): array => [$f, true], glob($this->installedRoot.'/*/theme.json') ?: [])];
        }

        foreach ($files as [$file, $installed]) {
            $dir = dirname($file);
            $slug = basename($dir);
            if ($installed && isset($found[$slug])) {
                continue; // çekirdek tema kazanır
            }

            try {
                $found[$slug] = $this->load($slug, $dir, $file, $installed);
            } catch (InvalidThemeManifest $e) {
                if (app()->isLocal() || app()->runningUnitTests()) {
                    throw $e;
                }
                Log::error($e->getMessage());
            }
        }

        // Parent zinciri: var olmalı ve döngü içermemeli.
        foreach ($found as $slug => $theme) {
            $seen = [$slug];
            $parent = $theme->parent;
            while ($parent !== null) {
                if (! isset($found[$parent]) || in_array($parent, $seen, true)) {
                    $e = InvalidThemeManifest::because($slug, "parent zinciri geçersiz ({$parent}).");
                    if (app()->isLocal() || app()->runningUnitTests()) {
                        throw $e;
                    }
                    Log::error($e->getMessage());
                    unset($found[$slug]);
                    break;
                }
                $seen[] = $parent;
                $parent = $found[$parent]->parent;
            }
        }

        ksort($found);

        return $this->themes = $found;
    }

    public function find(?string $slug): ?Theme
    {
        return $slug === null ? null : ($this->all()[$slug] ?? null);
    }

    public function flush(): void
    {
        $this->themes = null;
    }

    private function load(string $slug, string $dir, string $file, bool $installed = false): Theme
    {
        if (! preg_match(self::SLUG, $slug)) {
            throw InvalidThemeManifest::because($slug, 'klasör adı geçersiz.');
        }

        $manifest = json_decode((string) file_get_contents($file), true);

        if (! is_array($manifest)) {
            throw InvalidThemeManifest::because($slug, 'theme.json okunamadı (JSON hatası).');
        }

        foreach (['name', 'slug', 'version'] as $key) {
            if (! is_string($manifest[$key] ?? null) || $manifest[$key] === '') {
                throw InvalidThemeManifest::because($slug, "\"{$key}\" zorunlu.");
            }
        }

        if ($manifest['slug'] !== $slug) {
            throw InvalidThemeManifest::because($slug, 'slug klasör adıyla aynı olmalı.');
        }

        if (! preg_match('/^\d+\.\d+\.\d+$/', $manifest['version'])) {
            throw InvalidThemeManifest::because($slug, 'version semver olmalı (1.0.0).');
        }

        $parent = $manifest['parent'] ?? null;
        if ($parent !== null && (! is_string($parent) || ! preg_match(self::SLUG, $parent))) {
            throw InvalidThemeManifest::because($slug, 'parent geçersiz.');
        }

        foreach ((array) ($manifest['settings'] ?? []) as $group => $def) {
            foreach ((array) ($def['fields'] ?? []) as $key => $field) {
                $this->validateField($slug, "{$group}.{$key}", (array) $field);
            }
        }

        return new Theme($slug, $manifest['name'], $manifest['version'], $parent, $dir, $manifest, $installed);
    }

    /** @param array<string, mixed> $field */
    private function validateField(string $slug, string $key, array $field): void
    {
        $type = $field['type'] ?? null;

        if (! in_array($type, self::FIELD_TYPES, true)) {
            throw InvalidThemeManifest::because($slug, "{$key}: bilinmeyen tür.");
        }

        if (isset($field['token']) && ! preg_match('/^--[a-z][a-z0-9-]*$/', (string) $field['token'])) {
            throw InvalidThemeManifest::because($slug, "{$key}: token adı geçersiz.");
        }

        if ($type === 'text' && isset($field['token'])) {
            throw InvalidThemeManifest::because($slug, "{$key}: metin alanı CSS belirteci üretemez.");
        }

        if ($type === 'select' && ! in_array($field['default'] ?? null, (array) ($field['options'] ?? []), false)) {
            throw InvalidThemeManifest::because($slug, "{$key}: varsayılan değer seçenekler arasında olmalı.");
        }

        if ($type === 'color' && ! preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($field['default'] ?? ''))) {
            throw InvalidThemeManifest::because($slug, "{$key}: varsayılan renk #RRGGBB olmalı.");
        }

        if ($type === 'range' && (! isset($field['min'], $field['max']) || $field['default'] < $field['min'] || $field['default'] > $field['max'])) {
            throw InvalidThemeManifest::because($slug, "{$key}: min/max/default tutarsız.");
        }
    }
}
