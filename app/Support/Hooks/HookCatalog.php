<?php

declare(strict_types=1);

namespace App\Support\Hooks;

/**
 * Belgeli kanca adları (docs/HOOKS.md). Temalar/eklentiler yalnızca bunlara kayıt yapar; bilinmeyen ad geliştirmede uyarı üretir.
 * Eylem: o noktaya HTML ekler. Süzgeç: SUNUM verisini değiştirir (fiyat, stok, tutar süzülemez — iş mantığı temada olmaz).
 */
final class HookCatalog
{
    /** @var array<string, string> */
    public const array ACTIONS = [
        'head' => '<head> sonu (meta, preload). Satır içi betik/stil nonce taşımalı.',
        'body.open' => '<body> açılışı',
        'body.close' => '</body> öncesi',
        'header.after' => 'Üst bilgi (header) sonrası',
        'footer.before' => 'Alt bilgi öncesi',
        'footer.after' => 'Alt bilgi sonrası',
        'home.before' => 'Ana sayfa bölümlerinden önce',
        'home.after' => 'Ana sayfa bölümlerinden sonra',
        'category.before_grid' => 'Kategori/arama ürün ızgarasından önce (argüman: başlık)',
        'category.after_grid' => 'Ürün ızgarasından sonra',
        'product.before_title' => 'Ürün adından önce (argüman: ProductPage)',
        'product.after_price' => 'Fiyattan sonra (argüman: ProductPage)',
        'product.after_add_to_cart' => 'Sepete ekle düğmesinden sonra (argüman: ProductPage)',
        'product.after_summary' => 'Ürün özetinin sonunda (argüman: ProductPage)',
        'cart.before_totals' => 'Sepet özetinden önce (argüman: CartTotals)',
        'cart.after_totals' => 'Sepet özetinden sonra (argüman: CartTotals)',
        'checkout.before_summary' => 'Ödeme sayfasında sipariş özetinden önce',
        'account.menu' => 'Hesabım menüsünün sonuna öğe',
        'order.thank_you' => 'Sipariş sayfasının üstü (argüman: sipariş numarası)',
    ];

    /** @var array<string, string> */
    public const array FILTERS = [
        'body.classes' => 'list<string> — <body> sınıfları',
        'seo.title' => 'string — sayfa başlığı (site adı eklenmeden önce)',
        'product.card' => 'ProductCard — liste kartı verisi (withBadge vb.; fiyat değiştirilemez)',
        'theme.home_layout' => 'list<array{type, settings}> — ana sayfa blok düzeni',
    ];

    public static function known(string $name, bool $filter = false): bool
    {
        return array_key_exists($name, $filter ? self::FILTERS : self::ACTIONS) || str_starts_with($name, 'plugin.');
    }
}
