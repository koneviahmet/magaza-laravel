<?php

declare(strict_types=1);

namespace App\Support\Theme;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;

/**
 * Güvenli kısa kodlar (Faz 21.10): `[urunler kategori="damla-kehribar" adet="4"]`, `[buton url="/kampanyalar"]Kampanyalar[/buton]`.
 * Yalnızca kayıtlı adlar işlenir; öznitelikler düz metin (en fazla 10, 200 karakter); iç içe derinlik 3; bilinmeyen kısa kod olduğu gibi kalır.
 * Girdi temizlenmiş HTML'dir (HtmlSanitizer); kısa kod çıktısı View/Htmlable ise olduğu gibi, düz metin kaçışlanır.
 */
final class Shortcodes
{
    private const int MAX_DEPTH = 3;

    /** @var array<string, array{render: Closure(array<string, string>, string): mixed, source: string}> */
    private array $codes = [];

    public function register(string $name, Closure $render, string $source = 'core'): void
    {
        if (preg_match('/^[a-z][a-z0-9_-]{1,30}$/', $name)) {
            $this->codes[$name] = ['render' => $render, 'source' => $source];
        }
    }

    public function forgetSource(string $source): void
    {
        $this->codes = array_filter($this->codes, fn (array $c): bool => $c['source'] !== $source);
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->codes);
    }

    public function render(string $html, int $depth = 0): HtmlString
    {
        if ($this->codes === [] || $depth >= self::MAX_DEPTH || ! str_contains($html, '[')) {
            return new HtmlString($html);
        }

        // İçerik temizleyici, metin içindeki = ve " karakterlerini varlık olarak yazar; yalnızca [..] adaylarında çözülür.
        $html = (string) preg_replace_callback('/\[[a-z][^\[\]]{0,600}\]/u', fn (array $m): string => str_replace(['&#61;', '&#34;', '&quot;'], ['=', '"', '"'], $m[0]), $html);

        $names = implode('|', array_map(fn (string $n): string => preg_quote($n, '/'), array_keys($this->codes)));
        $pattern = '/\[('.$names.')((?:\s+[a-z_]+="[^"\]]{0,200}"){0,10})\s*\](?:(.*?)\[\/\1\])?/su';

        $out = preg_replace_callback($pattern, function (array $m) use ($depth): string {
            $attrs = [];
            preg_match_all('/([a-z_]+)="([^"]*)"/', $m[2], $pairs, PREG_SET_ORDER);
            foreach ($pairs as [, $key, $value]) {
                $attrs[$key] = html_entity_decode($value, ENT_QUOTES);
            }
            $inner = isset($m[3]) ? $this->render($m[3], $depth + 1)->toHtml() : '';
            $result = ($this->codes[$m[1]]['render'])($attrs, $inner);

            return match (true) {
                $result instanceof View => $result->render(),
                $result instanceof Htmlable => $result->toHtml(),
                is_string($result) => e($result),
                default => '',
            };
        }, $html);

        return new HtmlString($out ?? $html);
    }
}
