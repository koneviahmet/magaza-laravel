<?php

declare(strict_types=1);

namespace App\Support\Plugins;

use Illuminate\Support\Str;

/**
 * plugin.json (Faz 22.1). Doğrulanmış, değişmez tanım.
 *
 * Ad alanı her zaman `Plugins\{Studly}\` altındadır: eklenti otomatik yükleyicisi çekirdek (`App\`) sınıflarını
 * gölgeleyemez. Sağlayıcı sınıfı bu ad alanında ve `AbstractPlugin` alt sınıfıdır.
 */
final readonly class PluginManifest
{
    public const string SLUG = '/^[a-z][a-z0-9-]{1,31}$/';

    /** Eklenti ayar alanı türleri (blok alanlarıyla aynı temizleyici + şifreli `secret`). */
    public const array FIELD_TYPES = ['text', 'textarea', 'url', 'color', 'select', 'toggle', 'number', 'secret'];

    /**
     * @param  array<string, string>  $requiresPlugins  eklenti → semver kısıtı
     * @param  array<string, string>  $permissions  anahtar → etiket (izin adı: plugin.{slug}.{anahtar})
     * @param  array<string, array<string, mixed>>  $settings  alan → tanım
     * @param  array<string, mixed>  $manifest
     */
    public function __construct(
        public string $slug,
        public string $name,
        public string $version,
        public string $description,
        public string $author,
        public string $path,
        public bool $installed,
        public string $namespace,
        public string $provider,
        public ?string $requiresCore,
        public array $requiresPlugins,
        public array $permissions,
        public array $settings,
        public array $manifest,
    ) {}

    /** @param array<string, mixed> $json */
    public static function fromArray(string $dir, array $json, bool $installed): self
    {
        $slug = basename($dir);
        $fail = fn (string $reason): InvalidPluginManifest => InvalidPluginManifest::because($slug, $reason);

        if (! preg_match(self::SLUG, $slug) || ($json['slug'] ?? null) !== $slug) {
            throw $fail('"slug" klasör adıyla aynı olmalı (küçük harf, rakam, tire; 2–32).');
        }
        $name = trim(is_string($json['name'] ?? null) ? $json['name'] : '');
        if ($name === '' || mb_strlen($name) > 80) {
            throw $fail('"name" gerekli (en fazla 80 karakter).');
        }
        $version = is_string($json['version'] ?? null) ? $json['version'] : '';
        if (! preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/', $version)) {
            throw $fail('"version" semver olmalı (ör. 1.0.0).');
        }

        $namespace = 'Plugins\\'.Str::studly($slug).'\\';
        $provider = is_string($json['provider'] ?? null) ? $json['provider'] : $namespace.'Plugin';
        if (! str_starts_with($provider, $namespace) || ! preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]*$/', $provider)) {
            throw $fail("\"provider\" {$namespace} ad alanında olmalı.");
        }

        $requires = is_array($json['requires'] ?? null) ? $json['requires'] : [];
        $core = isset($requires['core']) && is_string($requires['core']) ? $requires['core'] : null;
        $plugins = [];
        foreach ((array) ($requires['plugins'] ?? []) as $other => $constraint) {
            if (! preg_match(self::SLUG, (string) $other) || ! is_string($constraint) || $other === $slug) {
                throw $fail('"requires.plugins" geçersiz: eklenti kodu → sürüm kısıtı.');
            }
            $plugins[(string) $other] = $constraint;
        }

        $permissions = [];
        foreach ((array) ($json['permissions'] ?? []) as $key => $label) {
            if (! preg_match('/^[a-z][a-z0-9_]{1,40}$/', (string) $key) || ! is_string($label)) {
                throw $fail('"permissions" anahtarları küçük harf/alt çizgi, değerleri etiket olmalı.');
            }
            $permissions[(string) $key] = mb_substr($label, 0, 120);
        }

        $settings = [];
        foreach ((array) ($json['settings'] ?? []) as $key => $field) {
            if (! preg_match('/^[a-z][a-z0-9_]{0,40}$/', (string) $key) || ! is_array($field) || ! in_array($field['type'] ?? 'text', self::FIELD_TYPES, true)) {
                throw $fail("\"settings.{$key}\" geçersiz (türler: ".implode(', ', self::FIELD_TYPES).').');
            }
            $settings[(string) $key] = $field;
        }

        return new self(
            slug: $slug,
            name: $name,
            version: $version,
            description: mb_substr(is_string($json['description'] ?? null) ? $json['description'] : '', 0, 300),
            author: mb_substr(is_string($json['author'] ?? null) ? $json['author'] : '', 0, 80),
            path: $dir,
            installed: $installed,
            namespace: $namespace,
            provider: $provider,
            requiresCore: $core,
            requiresPlugins: $plugins,
            permissions: $permissions,
            settings: $settings,
            manifest: $json,
        );
    }

    /** Eklentinin tabloları bu önekle başlamalı: plg_{slug}_ */
    public function tablePrefix(): string
    {
        return 'plg_'.str_replace('-', '_', $this->slug).'_';
    }

    public function permissionName(string $key): string
    {
        return "plugin.{$this->slug}.{$key}";
    }

    public function migrationsPath(): ?string
    {
        return is_dir($this->path.'/database/migrations') ? $this->path.'/database/migrations' : null;
    }

    /** Kanca/kısa kod kaynağı */
    public function source(): string
    {
        return 'plugin:'.$this->slug;
    }
}
