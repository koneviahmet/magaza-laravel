<?php

declare(strict_types=1);

namespace App\Support\Install;

use InvalidArgumentException;

/**
 * .env dosyasını güvenle günceller: var olan anahtarın satırını değiştirir, yoksa sona ekler;
 * yorumlar ve sıra korunur. Değerler gerektiğinde tırnaklanır ve kaçışlanır; satır sonu içeren değer reddedilir.
 */
final class EnvWriter
{
    /** @param array<string, string|int|bool|null> $values */
    public static function write(string $path, array $values, ?string $template = null): void
    {
        $content = is_file($path) ? (string) file_get_contents($path) : (string) ($template !== null && is_file($template) ? file_get_contents($template) : '');

        foreach ($values as $key => $value) {
            if (! preg_match('/^[A-Z][A-Z0-9_]*$/', $key)) {
                throw new InvalidArgumentException("Geçersiz ortam anahtarı: {$key}");
            }

            $line = $key.'='.self::format($value);
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

            $content = preg_match($pattern, $content)
                ? (string) preg_replace_callback($pattern, fn (): string => $line, $content, 1)
                : rtrim($content, "\n")."\n".$line."\n";
        }

        $tmp = $path.'.tmp-'.bin2hex(random_bytes(4));
        file_put_contents($tmp, $content);
        @chmod($tmp, 0600); // .env yalnızca sahibince okunur
        rename($tmp, $path);
    }

    public static function format(string|int|bool|null $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $value = (string) $value;
        if (str_contains($value, "\n") || str_contains($value, "\r")) {
            throw new InvalidArgumentException('Ortam değeri satır sonu içeremez.');
        }

        return preg_match('/^[A-Za-z0-9_.\/:@,+-]*$/', $value) ? $value : '"'.addcslashes($value, '"\\$').'"';
    }

    /** Mevcut .env değerini okur (yalnızca basit KEY=değer satırları). */
    public static function read(string $path, string $key): ?string
    {
        if (! is_file($path) || ! preg_match('/^'.preg_quote($key, '/').'=(.*)$/m', (string) file_get_contents($path), $m)) {
            return null;
        }

        return trim($m[1], " \"'");
    }
}
