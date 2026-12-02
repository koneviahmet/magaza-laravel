<?php

declare(strict_types=1);

namespace App\Support\Blocks;

use App\Support\Html\HtmlSanitizer;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Blok ayarlarını tanıma göre temizler (beyaz liste): bilinmeyen alan atılır, değer türüne zorlanır, HTML temizlenir,
 * bağlantılar yalnızca site içi (/…) ya da https://. Ham girdi asla görünüme gitmez (Faz 21.5).
 */
final class BlockSanitizer
{
    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function clean(array $fields, array $values, int $depth = 0): array
    {
        $clean = [];
        foreach ($fields as $key => $field) {
            $value = $values[$key] ?? ($field['default'] ?? null);
            $clean[$key] = self::value($field, $value, $depth);
        }

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $v
     * @return array{device: string, audience: string, starts_at: string|null, ends_at: string|null}
     */
    public static function visibility(array $v): array
    {
        $date = function (mixed $d): ?string {
            try {
                return filled($d) ? Date::parse((string) $d)->toIso8601String() : null;
            } catch (Throwable) {
                return null;
            }
        };

        return [
            'device' => in_array($v['device'] ?? 'all', ['all', 'mobile', 'desktop'], true) ? (string) ($v['device'] ?? 'all') : 'all',
            'audience' => in_array($v['audience'] ?? 'all', ['all', 'guest', 'customer'], true) ? (string) ($v['audience'] ?? 'all') : 'all',
            'starts_at' => $date($v['starts_at'] ?? null),
            'ends_at' => $date($v['ends_at'] ?? null),
        ];
    }

    /** @param array<string, mixed> $field */
    private static function value(array $field, mixed $value, int $depth): mixed
    {
        $max = (int) ($field['max'] ?? 0);

        return match ($field['type'] ?? 'text') {
            'text' => mb_substr(trim(strip_tags((string) $value)), 0, $max ?: 200),
            'textarea' => mb_substr(trim(strip_tags((string) $value)), 0, $max ?: 2000),
            'richtext' => HtmlSanitizer::clean(is_string($value) ? $value : null),
            'url' => self::url((string) $value),
            'image' => self::image((string) $value),
            'color' => is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : ($field['default'] ?? null),
            'select' => array_key_exists((string) $value, (array) ($field['options'] ?? [])) ? (string) $value : ($field['default'] ?? null),
            'toggle' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'number' => is_numeric($value) ? max((int) ($field['min'] ?? 0), min((int) ($field['max'] ?? 1000), (int) $value)) : ($field['default'] ?? null),
            'category' => is_numeric($value) ? (int) $value : null,
            'datetime' => self::date($value),
            'repeater' => $depth > 0 ? [] : array_map(
                fn (array $item): array => self::clean((array) ($field['fields'] ?? []), $item, $depth + 1),
                array_slice(array_values(array_filter((array) $value, is_array(...))), 0, (int) ($field['max_items'] ?? 12)),
            ),
            default => null,
        };
    }

    public static function url(string $url): ?string
    {
        $url = trim($url);

        return preg_match('#^(/(?!/)[^\s]*|https://[^\s]+)$#', $url) ? mb_substr($url, 0, 500) : null;
    }

    /** Panelden yüklenen (public diskte "blocks/") ya da https görsel. */
    private static function image(string $path): ?string
    {
        $path = trim($path);
        if (preg_match('#^blocks/[A-Za-z0-9/_.-]+\.(jpe?g|png|webp|avif)$#i', $path) && ! str_contains($path, '..')) {
            return $path;
        }

        return str_starts_with($path, 'https://') ? self::url($path) : null;
    }

    private static function date(mixed $value): ?string
    {
        try {
            return filled($value) ? Date::parse((string) $value)->toIso8601String() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
