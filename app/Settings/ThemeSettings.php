<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/** Aktif tema ve tema başına özelleştirmeler. */
class ThemeSettings extends Settings
{
    /** Aktif tema; null ise config('store.theme'). */
    public ?string $active = null;

    /** @phpstan-var array<string, array<string, string|int|float|bool|null>> — tema başına ayar değerleri: slug => ['colors.primary' => — '#5B3A22', ...] (tema değişince eskisi kaybolmaz). */
    public array $values;

    /** @phpstan-var array<string, array<int, array{type: string, settings?: array<string, string|int|float|bool|null>}>> Tema başına ana sayfa bölümleri: slug => [['type' => 'hero', 'settings' => — [...]], ...] */
    public array $layouts;

    /** Değer değişince artırılır; CSS önbellek anahtarına girer. */
    public int $revision;

    /** @phpstan-var array<string, array<string, list<array<string, mixed>>>> tema → bölge → bloklar (Faz 21.5) */
    public array $regions = [];

    public static function group(): string
    {
        return 'theme';
    }
}
