# Kanca Kataloğu

WordPress'teki `add_action` / `add_filter` karşılığı (Faz 21.1). Temalar `theme.php` içinden `ThemeContext` ile, eklentiler (Faz 22) kendi sağlayıcılarından kayıt yapar. Kaynak: `app/Support/Hooks/HookCatalog.php` — bu dosya ile birlikte güncel tutulur.

```bash
php artisan theme:hooks     # katalog + şu an kayıtlı dinleyiciler (kaynak, öncelik)
```

## Kurallar

- **Eylem (action):** o noktaya HTML ekler. Dönüş: `View`, `Htmlable` (olduğu gibi), düz metin (**kaçışlanır**), `null` (hiçbir şey).
- **Süzgeç (filter):** **sunum verisini** değiştirir ve aynı tipte döndürür. Fiyat, stok, tutar, sipariş, sepet süzülemez — iş mantığı temada olmaz (K-085). `product.card` süzgecinin çıktısı fiyat/stok alanları değişmişse tümüyle yok sayılır (özgün kart kullanılır).
- **Öncelik:** küçük olan önce çalışır (varsayılan 10); eşitse kayıt sırası.
- **Kaynak:** her kayıt `core`, `theme` ya da `plugin:{ad}` ile işaretlenir. Tema değişince ya da önizlemede `theme` kayıtları silinip yeniden yüklenir.
- Katalogda olmayan ad geliştirme ortamında uyarı üretir. Eklentiler kendi kancalarını `plugin.` önekiyle tanımlayabilir.
- Satır içi `<script>`/`<style>` basan eylem CSP nonce'u taşımalıdır (`nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"`).

## Kullanım

```php
// theme.php
return function (ThemeContext $theme): void {
    $theme->action('product.after_price', 'partials.taksit-ipucu');            // theme:: görünümü; $arg = ilk argüman
    $theme->action('footer.before', fn () => view('theme::partials.rozetler'), 5);
    $theme->filter('body.classes', fn (array $c): array => [...$c, 'tema-x']);
    $theme->filter('product.card', fn (ProductCard $card): ProductCard => $card->withBadge('El yapımı'));
};
```

```blade
{{-- Görünümde kanca noktası açmak (çekirdek/tema) --}}
@hook('product.after_price', $product)
{{-- Süzgeç --}}
<body class="{{ implode(' ', hook_filter('body.classes', ['antialiased'])) }}">
```

## Eylemler

| Ad | Nerede | Argüman |
|---|---|---|
| `head` | `<head>` sonu (meta, preload) | — |
| `body.open` | `<body>` açılışı | — |
| `body.close` | `</body>` öncesi | — |
| `header.after` | Üst bilgi sonrası | — |
| `footer.before` | Alt bilgi öncesi | — |
| `footer.after` | Alt bilgi sonrası | — |
| `home.before` | Ana sayfa bloklarından önce | — |
| `home.after` | Ana sayfa bloklarından sonra | — |
| `category.before_grid` | Kategori/arama ızgarasından önce | başlık |
| `category.after_grid` | Ürün ızgarasından sonra | — |
| `product.before_title` | Ürün adından önce | `ProductPage` |
| `product.after_price` | Fiyattan sonra | `ProductPage` |
| `product.after_add_to_cart` | Sepete ekle düğmesinden sonra | `ProductPage` |
| `product.after_summary` | Ürün özetinin sonunda | `ProductPage` |
| `cart.before_totals` | Sepet özetinden önce | `CartTotals` |
| `cart.after_totals` | Sepet özetinden sonra | `CartTotals` |
| `checkout.before_summary` | Ödeme sayfasında sipariş özetinden önce | — |
| `account.menu` | Hesabım menüsünün sonu | — |
| `order.thank_you` | Sipariş sayfasının üstü | sipariş numarası |

Çekirdeğin kendisi `body.open`'a (öncelik 0) canlı önizleme çubuğunu ekler.

## Süzgeçler

| Ad | Değer tipi | Not |
|---|---|---|
| `body.classes` | `list<string>` | `<body>` sınıfları |
| `seo.title` | `string` | Sayfa başlığı (site adı eklenmeden önce) |
| `product.card` | `ProductCard` | Liste kartı (rozet ekleme vb.); fiyat/stok değişirse süzgeç yok sayılır; ikinci argüman model |
| `theme.home_layout` | `list<array{type, settings}>` | v1 ana sayfa düzeni |

## Yeni kanca noktası eklemek (çekirdek geliştirici)

1. `HookCatalog::ACTIONS` ya da `FILTERS`'a ad ve açıklama ekle.
2. Sade görünümüne `@hook('ad', $arg)` ya da `hook_filter('ad', $deger)` koy.
3. Bu tabloyu güncelle; `tests/Feature/Theme/HooksTest.php`'ye örnek ekle.
4. Süzgeç iş verisi taşıyorsa (fiyat, tutar…) **ekleme** — bu alan Action'larındır.
