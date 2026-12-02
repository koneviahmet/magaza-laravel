<?php

declare(strict_types=1);

namespace App\Support\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer as SymfonySanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Zengin metni (ürün/kategori açıklaması) kaydetmeden önce izinli etiketlere indirger (XSS).
 */
final class HtmlSanitizer
{
    private static ?SymfonySanitizer $sanitizer = null;

    public static function clean(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        return self::sanitizer()->sanitize($html);
    }

    private static function sanitizer(): SymfonySanitizer
    {
        return self::$sanitizer ??= new SymfonySanitizer(
            (new HtmlSanitizerConfig)
                ->allowElement('p')->allowElement('br')->allowElement('strong')->allowElement('b')
                ->allowElement('em')->allowElement('i')->allowElement('u')->allowElement('s')
                ->allowElement('ul')->allowElement('ol')->allowElement('li')
                ->allowElement('h2')->allowElement('h3')->allowElement('h4')
                ->allowElement('blockquote')->allowElement('hr')
                ->allowElement('a', ['href', 'title'])
                ->allowLinkSchemes(['https', 'mailto'])
                ->forceAttribute('a', 'rel', 'noopener nofollow')
                ->withMaxInputLength(100_000)
        );
    }
}
