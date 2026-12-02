<?php

declare(strict_types=1);

use App\Support\Theme\ThemeContext;

/*
 * Kehribar teması — yalnızca sunum kaydı (K-085).
 * Kanca kataloğu: docs/HOOKS.md · Tema sistemi: docs/THEMES.md
 */
return function (ThemeContext $theme): void {
    // Ürün fiyatının altına taksit ipucu (tema ayarından; fiyat hesaplamaz, yalnızca metin).
    $theme->action('product.after_price', 'partials.taksit-ipucu');

    // <body> sınıfı: tema CSS'inde ince ayar için.
    $theme->filter('body.classes', fn (array $classes): array => [...$classes, 'tema-kehribar']);

    // En üstte "Duyuru şeridi" bölgesi (theme.json "regions").
    $theme->action('body.open', fn () => view('theme::partials.duyuru-bolgesi'), 20);

    // İçerikte [vurgu]metin[/vurgu]
    $theme->shortcode('vurgu', fn (array $attrs, string $inner) => view('theme::partials.vurgu', ['inner' => $inner]));
};
