<?php

declare(strict_types=1);

namespace App\Domain\Content\Actions;

use App\Models\User;
use App\Settings\ThemeSettings;
use App\Support\Theme\ThemeManager;
use App\Support\Theme\ThemeServiceProvider;
use App\Support\Theme\TokenCompiler;
use InvalidArgumentException;

/**
 * Tema seçimi, tema ayarları ve ana sayfa bölümleri — tek yazma yolu.
 * Değerler manifest tanımına göre beyaz listeden geçer; geçersiz olanlar atılır.
 */
final readonly class UpdateThemeSettingsAction
{
    public function __construct(private ThemeManager $themes) {}

    /**
     * @param  array<string, mixed>  $values  'colors.primary' => '#...'
     * @param  list<array<string, mixed>>|null  $layout  [['type' => 'hero', 'settings' => [...]], ...] (güvenilmeyen girdi)
     */
    public function handle(string $slug, array $values, ?array $layout = null, ?User $user = null, bool $activate = false): void
    {
        $clean = $this->cleanValues($slug, $values);

        $settings = resolve(ThemeSettings::class);
        $settings->values = [...$settings->values, $slug => $clean];

        $this->saveRest($slug, $layout, $activate, $settings, $user);
    }

    /**
     * Ayar değerlerini manifest tanımına göre temizler (kaydetme ve canlı önizleme ortak).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function cleanValues(string $slug, array $values): array
    {
        $theme = $this->themes->repository()->find($slug) ?? throw new InvalidArgumentException("Tema bulunamadı: {$slug}");
        $groups = $this->themes->settingGroups($theme);
        $fonts = $this->themes->fonts($theme);

        $clean = [];
        foreach ($groups as $group => $def) {
            foreach ($def['fields'] as $key => $field) {
                $k = "{$group}.{$key}";
                if (array_key_exists($k, $values)) {
                    $v = TokenCompiler::sanitize($field, $values[$k], $fonts);
                    if ($v !== null) {
                        $clean[$k] = $v;
                    }
                }
            }
        }

        return $clean;
    }

    /** @param list<array<string, mixed>>|null $layout */
    private function saveRest(string $slug, ?array $layout, bool $activate, ThemeSettings $settings, ?User $user): void
    {
        $theme = $this->themes->repository()->find($slug) ?? throw new InvalidArgumentException("Tema bulunamadı: {$slug}");

        if ($layout !== null) {
            $allowed = $theme->homeSections() !== [] ? $theme->homeSections() : $this->sectionTypesFor($slug);
            $settings->layouts = [...$settings->layouts, $slug => array_values(array_map(
                fn (array $s): array => ['type' => (string) $s['type'], 'settings' => $this->cleanSectionSettings((array) ($s['settings'] ?? []))],
                array_filter($layout, fn (array $s): bool => in_array($s['type'] ?? null, $allowed, true)),
            ))];
            // v1 ana sayfa düzeni = "home" bölgesi (Faz 21.5): iki ekran tek kaynağa yazar.
            $settings->regions[$slug]['home'] = array_values(array_map(fn (array $s): array => [...$s, 'visibility' => []], $settings->layouts[$slug]));
        }

        if ($activate) {
            $settings->active = $slug;
        }

        $settings->revision++;
        $settings->save();

        ThemeServiceProvider::apply();

        activity('theme')->causedBy($user)->withProperties(['theme' => $slug, 'activated' => $activate])->log('Tema ayarları güncellendi');
    }

    /** @return list<string> */
    private function sectionTypesFor(string $slug): array
    {
        $previous = $this->themes->override();
        $this->themes->activate($slug);
        $types = $this->themes->homeSectionTypes();
        $this->themes->activate($previous);

        return $types;
    }

    /**
     * Bölüm ayarları düz metin/sayı; URL yalnızca site içi veya https.
     *
     * @param  array<mixed>  $settings
     * @return array<string, mixed>
     */
    private function cleanSectionSettings(array $settings): array
    {
        $clean = [];

        foreach ($settings as $key => $value) {
            if (! is_string($key) || ! preg_match('/^[a-z_]{1,40}$/', $key)) {
                continue;
            }

            if (is_int($value) || is_bool($value)) {
                $clean[$key] = $value;
            } elseif (is_string($value)) {
                $value = mb_substr(strip_tags($value), 0, 2000);
                if (str_ends_with($key, '_url') && (! str_starts_with($value, '/') || str_starts_with($value, '//')) && ! str_starts_with($value, 'https://')) {
                    continue;
                }
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
