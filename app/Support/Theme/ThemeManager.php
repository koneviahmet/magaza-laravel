<?php

declare(strict_types=1);

namespace App\Support\Theme;

use App\Settings\ThemeSettings;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Aktif temanın tek giriş noktası.
 *
 * Çözümleme: (önizleme/test ezmesi) → ThemeSettings::active → config('store.theme') → 'sade'.
 * Görünüm zinciri: sites/{code}/views → aktif → parent(lar) → sade.
 */
final class ThemeManager
{
    public const string FALLBACK = 'sade';

    private ?string $override = null;

    private ?Theme $resolved = null;

    /** @var array<string, mixed>|null Canlı önizlemede kaydedilmemiş ayar değerleri (yalnızca o yönetici, o istek) */
    private ?array $previewValues = null;

    public function __construct(private readonly ThemeRepository $repository) {}

    public function repository(): ThemeRepository
    {
        return $this->repository;
    }

    public function active(): Theme
    {
        if ($this->resolved instanceof Theme) {
            return $this->resolved;
        }

        foreach ([$this->override, $this->storedActive(), config('store.theme'), self::FALLBACK] as $slug) {
            $theme = $this->repository->find(is_string($slug) ? $slug : null);
            if ($theme instanceof Theme) {
                return $this->resolved = $theme;
            }
        }

        throw InvalidThemeManifest::because(self::FALLBACK, 'varsayılan tema bulunamadı.');
    }

    /** Çözümlemeyi sıfırlar (ayar değişince / yeni istekte). Ezme korunur. */
    public function refresh(): void
    {
        $this->resolved = null;
        $this->repository->flush();
    }

    /** Geçerli ezme (önizleme/test) — geçici değiştirip geri almak için. */
    public function override(): ?string
    {
        return $this->override;
    }

    /** Önizleme ve testler için istek boyunca tema ezmesi. */
    public function activate(?string $slug): void
    {
        $this->override = $slug;
        $this->resolved = null;
    }

    /** @return list<Theme> Aktiften köke: [zarif, sade] */
    public function chain(?Theme $theme = null): array
    {
        $chain = [];
        $current = $theme ?? $this->active();

        while ($current instanceof Theme && ! in_array($current, $chain, true)) {
            $chain[] = $current;
            $current = $this->repository->find($current->parent);
        }

        $fallback = $this->repository->find(self::FALLBACK);
        if ($fallback instanceof Theme && ! in_array($fallback, $chain, true)) {
            $chain[] = $fallback;
        }

        return $chain;
    }

    /** @return list<string> Görünüm arama sırası */
    public function viewPaths(): array
    {
        $paths = [base_path('sites/'.config('store.code').'/views')];

        foreach ($this->chain() as $theme) {
            $paths[] = $theme->path.'/views';
        }

        return array_values(array_unique(array_filter($paths, is_dir(...))));
    }

    /** @return list<string> Çeviri JSON yolları (kökten aktife: sonra eklenen kazanır) */
    public function langPaths(): array
    {
        return array_values(array_filter(
            array_map(fn (Theme $t): string => $t->path.'/lang', array_reverse($this->chain())),
            is_dir(...),
        ));
    }

    /**
     * Zincir boyunca birleşmiş ayar alanları (alt tema kazanır).
     *
     * @return array<string, array{label: string, fields: array<string, array<string, mixed>>}>
     */
    public function settingGroups(?Theme $theme = null): array
    {
        $groups = [];

        foreach (array_reverse($this->chain($theme)) as $t) {
            foreach ($t->settingGroups() as $group => $def) {
                $groups[$group]['label'] = (string) ($def['label'] ?? $groups[$group]['label'] ?? $group);
                foreach ((array) ($def['fields'] ?? []) as $key => $field) {
                    if ($field === null) {
                        unset($groups[$group]['fields'][$key]);
                    } else {
                        $groups[$group]['fields'][$key] = (array) $field;
                    }
                }
                $groups[$group]['fields'] ??= [];
            }
        }

        // Her grup label + fields içerir (yukarıda atanır); tipi açıkça kur.
        return array_map(fn (array $g): array => ['label' => (string) ($g['label'] ?? ''), 'fields' => (array) ($g['fields'] ?? [])], $groups);
    }

    /**
     * Zincir boyunca seçilebilir şablonlar (alt tema kazanır). Panelde sayfa formu bunları listeler.
     *
     * @return array<string, string> şablon → etiket
     */
    public function templates(string $type): array
    {
        $templates = [];
        foreach (array_reverse($this->chain()) as $theme) {
            $templates = [...$templates, ...$theme->templates($type)];
        }

        return $templates;
    }

    /**
     * Şablon hiyerarşisi (Faz 21.3): ilk VAR OLAN görünüm. Adaylar en özelden en genele.
     * Örn. ['templates.product-damla-kehribar', 'templates.product-cat-kehribar', 'pages.product'].
     *
     * @param  list<string>  $candidates  theme:: ad alanında, sonuncusu her zaman var olan varsayılan
     * @return list<string>
     */
    public static function hierarchy(array $candidates): array
    {
        return array_values(array_map(fn (string $c): string => 'theme::'.$c, array_filter($candidates, fn (string $c): bool => (bool) preg_match('/^[a-z0-9._-]+$/', $c))));
    }

    /**
     * Temanın blok bölgeleri (theme.json "regions"; alt tema ekler). "home" her zaman vardır.
     *
     * @return array<string, string> bölge → etiket
     */
    public function regions(): array
    {
        $regions = ['home' => 'Ana sayfa'];
        foreach (array_reverse($this->chain()) as $theme) {
            $regions = [...$regions, ...array_map(strval(...), (array) ($theme->manifest['regions'] ?? []))];
        }

        return array_filter($regions, fn (string $label, string $key): bool => (bool) preg_match('/^[a-z][a-z0-9_]{1,40}$/', $key), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Bölgedeki bloklar. "home": kayıtlı bölge → eski ana sayfa düzeni (v1) → manifest varsayılanı.
     *
     * @return list<array{type: string, settings: array<string, mixed>, visibility: array<string, mixed>}>
     */
    public function regionBlocks(string $region, ?string $theme = null): array
    {
        $slug = $theme ?? $this->active()->slug;
        $stored = $this->settings()?->regions[$slug][$region] ?? null;

        if (is_array($stored)) {
            return array_values(array_map(fn (array $b): array => ['type' => (string) ($b['type'] ?? ''), 'settings' => (array) ($b['settings'] ?? []), 'visibility' => (array) ($b['visibility'] ?? [])], array_filter($stored, is_array(...))));
        }

        return $region === 'home'
            ? array_map(fn (array $s): array => ['type' => $s['type'], 'settings' => $s['settings'], 'visibility' => []], $this->homeLayout())
            : [];
    }

    /** @return array<string, string> konum → etiket */
    public function menuLocations(): array
    {
        $locations = [];
        foreach (array_reverse($this->chain()) as $theme) {
            $locations = [...$locations, ...$theme->menuLocations()];
        }

        return $locations;
    }

    /** @return list<string> Zincirdeki izinli yazı tipleri */
    public function fonts(?Theme $theme = null): array
    {
        $fonts = [];
        foreach ($this->chain($theme) as $t) {
            $fonts = [...$fonts, ...$t->fonts()];
        }

        return array_values(array_unique($fonts));
    }

    /** Ayar değeri: kayıtlı (geçerliyse) → manifest varsayılanı → $default. */
    public function setting(string $key, mixed $default = null): mixed
    {
        [$group, $field] = array_pad(explode('.', $key, 2), 2, null);
        $definition = $this->settingGroups()[$group]['fields'][$field] ?? null;

        if ($definition === null) {
            return $default;
        }

        $stored = $this->storedValues()[$key] ?? null;
        $clean = $stored === null ? null : TokenCompiler::sanitize($definition, $stored, $this->fonts());

        return $clean ?? $definition['default'] ?? $default;
    }

    /** @return array<string, mixed> */
    public function storedValues(?string $slug = null): array
    {
        if ($this->previewValues !== null && ($slug === null || $slug === $this->active()->slug)) {
            return $this->previewValues;
        }

        return $this->settings()?->values[$slug ?? $this->active()->slug] ?? [];
    }

    /** @param array<string, mixed>|null $values Canlı önizleme taslağı (null = kapalı) */
    public function preview(?array $values): void
    {
        $this->previewValues = $values;
    }

    public function previewing(): bool
    {
        return $this->previewValues !== null;
    }

    /** ":root{...}" — önbellekli; ayarlar değişince revision artar. */
    public function tokensCss(): string
    {
        $theme = $this->active();
        $revision = $this->settings()->revision ?? 0;
        $compile = fn (): string => (new TokenCompiler)->compile($this->settingGroups(), $this->storedValues(), $this->fonts());

        if ($this->previewValues !== null) {
            return $compile(); // taslak önbelleğe yazılmaz
        }

        return Cache::rememberForever("theme-css:{$theme->slug}:{$revision}", fn (): string => (new TokenCompiler)->compile(
            $this->settingGroups(),
            $this->storedValues(),
            $this->fonts(),
        ));
    }

    /** @return list<array{type: string, settings: array<string, mixed>}> */
    public function homeLayout(): array
    {
        $theme = $this->active();
        $stored = $this->settings()?->layouts[$theme->slug] ?? null;

        if (is_array($stored)) {
            return array_values(array_map(fn (array $s): array => ['type' => $s['type'], 'settings' => $s['settings'] ?? []], array_filter($stored, is_array(...))));
        }

        foreach ($this->chain() as $t) {
            if ($t->defaultHomeLayout() !== []) {
                return $t->defaultHomeLayout();
            }
        }

        return [];
    }

    /** @return list<string> */
    public function homeSectionTypes(): array
    {
        foreach ($this->chain() as $t) {
            if ($t->homeSections() !== []) {
                return $t->homeSections();
            }
        }

        return [];
    }

    private function storedActive(): ?string
    {
        return $this->settings()?->active;
    }

    private function settings(): ?ThemeSettings
    {
        try {
            $settings = resolve(ThemeSettings::class);
            $settings->toArray(); // tembel yüklemeyi burada tetikle (tablo yoksa yakala)

            return $settings;
        } catch (Throwable) {
            return null; // ilk kurulum: ayar tablosu henüz yok
        }
    }
}
