<?php

declare(strict_types=1);

namespace App\Support\Theme;

/**
 * Tema ayarlarını CSS değişkenlerine çevirir. Beyaz liste: ham kullanıcı değeri asla basılmaz.
 */
final class TokenCompiler
{
    private const array SERIF = ['Cormorant Garamond', 'Playfair Display', 'Lora', 'Libre Baskerville', 'EB Garamond'];

    /**
     * @param  array<string, array{label: string, fields: array<string, array<string, mixed>>}>  $groups
     * @param  array<string, mixed>  $values
     * @param  list<string>  $fonts
     */
    public function compile(array $groups, array $values, array $fonts): string
    {
        $vars = [];

        foreach ($groups as $group => $def) {
            foreach ($def['fields'] as $key => $field) {
                if (! isset($field['token'])) {
                    continue;
                }

                $value = self::sanitize($field, $values["{$group}.{$key}"] ?? null, $fonts) ?? self::sanitize($field, $field['default'] ?? null, $fonts);

                if ($value !== null) {
                    $vars[(string) $field['token']] = $this->render($field, $value);
                }
            }
        }

        if (isset($vars['--color-primary'])) {
            $vars['--color-on-primary'] = self::readableOn($vars['--color-primary']);
        }

        $body = implode('', array_map(fn (string $k, string $v): string => "{$k}:{$v};", array_keys($vars), $vars));

        return ":root{{$body}}";
    }

    /**
     * Tipine göre doğrulanmış değer ya da null.
     *
     * @param  array<string, mixed>  $field
     * @param  list<string>  $fonts
     */
    public static function sanitize(array $field, mixed $value, array $fonts = []): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($field['type'] ?? null) {
            'color' => is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : null,
            'font' => is_string($value) && in_array($value, $fonts, true) ? $value : null,
            'select' => in_array($value, (array) ($field['options'] ?? []), false) ? $value : null,
            'range' => is_numeric($value) && $value >= ($field['min'] ?? PHP_INT_MIN) && $value <= ($field['max'] ?? PHP_INT_MAX) ? $value + 0 : null,
            'toggle' => is_bool($value) ? $value : (in_array($value, [0, 1, '0', '1'], true) ? (bool) $value : null),
            'text' => is_string($value) ? mb_substr(strip_tags($value), 0, 500) : null,
            default => null,
        };
    }

    /** @param array<string, mixed> $field */
    private function render(array $field, mixed $value): string
    {
        return match ($field['type']) {
            'font' => "'{$value}', ".(in_array($value, self::SERIF, true) ? 'ui-serif, Georgia, serif' : 'ui-sans-serif, system-ui, sans-serif'),
            'select' => (string) ($field['map'][$value] ?? $value),
            'range' => $value.($field['unit'] ?? ''),
            default => (string) $value,
        };
    }

    /** Ana renk üstünde okunur yazı rengi (WCAG göreli parlaklık). */
    public static function readableOn(string $hex): string
    {
        return self::luminance($hex) > 0.4 ? '#111111' : '#ffffff';
    }

    public static function contrastRatio(string $a, string $b): float
    {
        [$l1, $l2] = [self::luminance($a), self::luminance($b)];

        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $rgb = array_map(fn (string $c): float => hexdec($c) / 255, str_split(ltrim($hex, '#'), 2));
        $lin = array_map(fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, $rgb);

        return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
    }
}
