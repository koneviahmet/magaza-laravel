# Tema Sistemi (v2 — WordPress tarzı)

Her site, panelden (**Ayarlar → Temalar / Tema / Bölgeler**) tema seçer; renk, yazı tipi, düzen ve sayfa bölgelerini kod yazmadan özelleştirir. Yeni tema yalnızca değiştirmek istediği görünümleri içerir; gerisi üst temadan (en sonda **Sade**) gelir.

- Ayrıntılı tasarım: [plans/faz-21-tema-sistemi-v2.md](plans/faz-21-tema-sistemi-v2.md) (v1: [plans/faz-05-tema-sistemi.md](plans/faz-05-tema-sistemi.md))
- Kanca kataloğu: [HOOKS.md](HOOKS.md)
- Kararlar: K-085 (sınırlı PHP), K-086 (zip yükleme), K-089 (kampanya rozeti)

**WordPress'ten farkı:** tema rastgele PHP çalıştıramaz. Temadaki tek PHP dosyası `theme.php`'dir ve yalnızca `ThemeContext` ile **sunum kaydı** yapar (kanca, view composer, kısa kod). Veritabanı, Action, dış istek ve dosya yazma yasaktır; `ThemeCodeScanner` bunu kurulumda, `theme:validate`'te ve testlerde denetler.

| WordPress | Bu sistem |
|---|---|
| `functions.php` | `theme.php` (yalnızca `ThemeContext`) |
| `add_action` / `add_filter` | `$theme->action()` / `$theme->filter()` — [HOOKS.md](HOOKS.md) |
| Şablon hiyerarşisi (`single-{slug}.php`) | `templates/product-{slug}.blade.php` … (aşağıda) |
| Sayfa şablonu (Template Name) | `theme.json` `templates.page` + paneldeki "Şablon" seçimi |
| `register_nav_menus` | `theme.json` `menus` + `theme_menu('konum')` |
| Widget alanları / bloklar | `theme.json` `regions` + `@region('ad')` + `block.json` blokları |
| Customizer + canlı önizleme | **Ayarlar → Tema** + "Canlı önizleme" |
| Child theme | `"parent"` + panelden "Alt tema oluştur" |
| Shortcode | `$theme->shortcode()`; içerikte `[ad]` |
| Tema zip yükleme | **Ayarlar → Temalar** (varsayılan kapalı, yalnızca Süper Admin) |

## Klasör yapısı

```
themes/                          # Çekirdek temalar (depo ile gelir, panelden silinemez)
  sade/                          # Varsayılan tema — tüm görünümler burada
    theme.json
    theme.php                    # (isteğe bağlı) kanca/composer/kısa kod kaydı
    assets/css/theme.css         # Vite girişi (otomatik bulunur)
    lang/tr.json                 # Arayüz metinleri (anahtar = Türkçe metin)
    blocks/{tip}/                # (isteğe bağlı) temaya özel bloklar: block.json + view.blade.php
    views/
      layouts/app.blade.php
      partials/                  # header, footer, tracking, cookie-banner, announcement, breadcrumb, pagination
      components/                # <x-theme::product-card>, price, product-grid, placeholder-image
      sections/                  # v1 ana sayfa bölümleri (geriye uyum)
      templates/                 # Şablon hiyerarşisi dosyaları (aşağıda)
      pages/                     # home, category, product, cart, checkout, order, content-page, blog-*, ...
      account/, account/auth/, errors/
  zarif/                         # Sade'den türer; yalnızca farklı olanlar
  kehribar/                      # Yalnızca v2 ile yazılmış örnek tema (bölge, blok, kanca, şablon, kısa kod)
resources/blocks/{tip}/          # Çekirdek blok kütüphanesi (15 blok)
resources/css/theme-core.css     # Tüm temaların ortak Tailwind çekirdeği
storage/app/themes/{slug}/       # Panelden/CLI'dan KURULAN temalar (dağıtımda kaybolmaz)
sites/{STORE_CODE}/views/        # (isteğe bağlı) siteye özel görünüm ezmeleri — zincirin başı
```

## Görünüm çözümleme sırası

```
sites/{code}/views  →  {aktif}/views  →  {parent}/views  →  themes/sade/views
```

- Mağaza görünümleri `theme::` ad alanıyla çağrılır: `view('theme::pages.home')`, `<x-theme::product-card :product="$card" />`.
- Aktif tema: (önizleme) → panelde seçilen → `.env` `STORE_THEME` → `sade`. `ApplyTheme` middleware'i her mağaza isteğinde uygular; `theme.php` kayıtları her istekte aktif zincir için yeniden yüklenir.

## Şablon hiyerarşisi

İlk **var olan** görünüm kullanılır (en özelden en genele). Alt tema yalnızca ihtiyaç duyduğu dosyayı ekler.

| Sayfa | Adaylar |
|---|---|
| Ürün | `templates/product-{ürün-slug}` → `templates/product-cat-{ana-kategori-slug}` → `pages/product` |
| Kategori | `templates/category-{slug}` → `templates/category-{üst-kategori-slug}` → `pages/category` |
| Marka | `templates/brand-{slug}` → `pages/category` |
| Sayfa | (paneldeki şablon) `templates/page-{şablon}` → `templates/page-{sayfa-slug}` → `pages/content-page` |
| Blog yazısı | `templates/post-{kategori-slug}` → `pages/blog-post` |

Panelden seçilebilir sayfa şablonları `theme.json`'da tanımlanır (alt tema ekler/ezer):

```json
"templates": { "page": { "landing": "Açılış sayfası (tam genişlik, başlıksız)" } }
```

Şablon görünümü, varsayılanla aynı değişkenleri alır (`$page`, `$title`, `$seo` / `$product` …). Geçersiz ad (`[a-z0-9._-]` dışı) aday listesinden atılır.

## Menü konumları

```json
"menus": { "social": "Sosyal bağlantılar" }
```

Panel **İçerik → Menüler**'de konum listesi aktif zincirden gelir. Görünümde: `@foreach (theme_menu('social') as $item) … @endforeach` (öğe: `name`, `url`, `new_tab`, `children`; menü tanımlı değilse `null` → tema kendi varsayılanını çizer). Sade: `header`, `footer`.

## Bölgeler ve bloklar

Bölge, panelden blok eklenebilen bir alandır. Tema bölgelerini `theme.json`'da tanımlar, görünümde `@region('ad')` ile basar. `home` her temada vardır.

```json
"regions": { "announcement_bar": "Duyuru şeridi (en üst)" }
```

```blade
@region('announcement_bar')
```

Sade'nin bölgeleri: `home`, `header_top`, `footer_top`, `shop_sidebar`, `product_below`. Panel: **Ayarlar → Bölgeler** (`/yonetim/ayarlar/bolgeler`) — sürükle-bırak, kopyala, blok başına görünürlük.

### Blok yazma

`resources/blocks/{tip}/` (çekirdek), etkin eklentilerin `blocks/{tip}/`'ü ([PLUGINS.md](PLUGINS.md)) ya da `{tema}/blocks/{tip}/` (temaya özel; aynı tip öncekileri ezer):

```json
// block.json
{
  "name": "İki sütunlu açılış",
  "description": "Solda metin, sağda görsel",
  "icon": "heroicon-o-view-columns",
  "regions": ["home"],          // izinli bölgeler; "*" ya da yoksa: hepsi
  "cache": 600,                 // (isteğe bağlı) saniye; yalnızca "herkes" kitlesinde
  "super_admin_only": false,    // true: yalnızca Süper Admin ekleyebilir (ör. html bloğu)
  "settings": {
    "title": { "type": "text", "label": "Başlık", "max": 120 },
    "image": { "type": "image", "label": "Görsel" },
    "button_url": { "type": "url", "label": "Bağlantı", "default": "/ara" }
  }
}
```

`view.blade.php` temizlenmiş `$settings` dizisini alır; görsel için `block_image($settings['image'])`.

| Alan türü | Panel | Temizleme |
|---|---|---|
| `text` / `textarea` | Metin / çok satır | etiket ayıklanır, `max` (200 / 2000) |
| `richtext` | Zengin metin | `HtmlSanitizer` beyaz listesi |
| `url` | Metin | yalnızca site içi `/…` veya `https://` |
| `image` | Yükleme (public `blocks/`) | yalnızca `blocks/…(jpg|png|webp|avif)` veya `https://` |
| `color` | Renk | `#RRGGBB` |
| `select` | Seçim | `options` anahtarlarından biri |
| `toggle` / `number` | Anahtar / sayı | bool / `min`–`max` |
| `category` | Kategori seçimi | tamsayı kimlik |
| `datetime` | Tarih-saat | ISO 8601 |
| `repeater` | Tekrarlayıcı (`fields`, `max_items` ≤ 12) | tek düzey iç içe |

**Görünürlük (her blok):** cihaz (hepsi/mobil/masaüstü), kitle (herkes/misafir/üye), başlangıç–bitiş tarihi. Bir blok hata verirse yalnızca o blok atlanır, hata raporlanır.

**Çekirdek bloklar:** `hero`, `slider`, `banner`, `usp`, `category-showcase`, `featured-products`, `new-products`, `product-grid` (kaynak: öne çıkan/yeni/indirimli/kategori), `rich-text`, `faq`, `newsletter`, `countdown`, `video` (YouTube nocookie/Vimeo), `spacer`, `html` (Süper Admin).

v1 ana sayfa düzeni (`default_layout.home`, `sections/`) çalışmaya devam eder: `home` bölgesi kaydedilmemişse eski düzen kullanılır.

## theme.json

```json
{
  "name": "Kehribar",
  "slug": "kehribar",                 // klasör adıyla aynı, ^[a-z][a-z0-9-]{1,31}$
  "version": "1.0.0",                 // semver
  "parent": "sade",
  "description": "…",
  "author": "…",
  "requires": { "core": "^1.0" },     // çekirdek sürüm kısıtı (config store.core_version)
  "assets": { "css": "assets/css/theme.css" },      // çekirdek temalar: Vite girişi
  // kurulan paketler: { "dist": "dist/theme.css" } — önceden derlenmiş CSS
  "fonts": [{ "family": "Cormorant Garamond", "role": "heading" }],
  "settings": { "colors": { "label": "Renkler", "fields": { "primary": { "type": "color", "default": "#9a3412", "label": "Ana renk", "token": "--color-primary" } } } },
  "regions": { "announcement_bar": "Duyuru şeridi" },
  "menus": { "social": "Sosyal bağlantılar" },
  "templates": { "page": { "landing": "Açılış sayfası" } },
  "default_layout": { "home": [{ "type": "hero-split", "settings": { "title": "…" } }] }
}
```

### Ayar alanları (Ayarlar → Tema)

| Alan türü | Panel bileşeni | CSS belirteci üretir mi |
|---|---|---|
| `color` | Renk seçici (`#RRGGBB`) | Evet |
| `font` | Seçim (yalnızca zincirdeki `fonts`) | Evet (yedek yığınla) |
| `select` | Seçim (`map` ile CSS değeri) | `token` varsa |
| `range` | Sayı (`min`/`max`/`unit`) | `token` varsa |
| `toggle` | Anahtar | Hayır (Blade'de `theme_setting()`) |
| `text` | Metin | Hayır (yasak) |

- Alt tema ayarları üst temayla **birleşir**; aynı anahtar alt temada kazanır. `"fields": { "x": null }` üst temanın alanını kaldırır.
- Blade'de okuma: `theme_setting('promo.installments')`.
- Kayıtlı değerler beyaz listeden geçer; geçersiz değer varsayılana düşer — ham değer asla CSS'e basılmaz.

## theme.php (sınırlı PHP, K-085)

```php
<?php

declare(strict_types=1);

use App\Support\Theme\ThemeContext;

return function (ThemeContext $theme): void {
    // Eylem: kancaya görünüm (theme:: ad alanında; $arg / $args alır) ya da closure
    $theme->action('product.after_price', 'partials.taksit-ipucu');
    $theme->action('body.open', fn () => view('theme::partials.duyuru-bolgesi'), 20);

    // Süzgeç: SUNUM verisi (fiyat/stok/tutar süzülemez)
    $theme->filter('body.classes', fn (array $c): array => [...$c, 'tema-kehribar']);

    // View composer: theme:: görünümüne ek değişken
    $theme->composer('partials.footer', fn ($view) => $view->with('yil', now()->year));

    // Kısa kod: içerikte [vurgu]metin[/vurgu]
    $theme->shortcode('vurgu', fn (array $attrs, string $inner) => view('theme::partials.vurgu', ['inner' => $inner]));
};
```

- Zincirdeki her temanın `theme.php`'si kökten aktife doğru yüklenir (alt tema üstün kaydını tamamlar).
- Tema değişince (önizleme dâhil) önceki temanın kayıtları silinir; kayıtlar `theme` kaynağıyla işaretlidir.
- **Yasak (tarayıcı reddeder):** `App\Models\*`, `App\Domain\*\Actions\*` (salt okunan `MenuBuilder`, `LegalDocumentActions` hariç), `App\Support\Install\*`, `DB`/`Http`/`Storage`/`File`/`Mail`/`Config`/`Auth` gibi statik çağrılar, `save()/create()/update()/delete()` gibi yazma yöntemleri, `exec`/`file_put_contents`/`curl_*`/`env()` gibi fonksiyonlar, süper globaller, ters tırnak, `include`/`require`/`eval`. Aynı tarama görünümlerdeki `@php` bloklarına da uygulanır.

## Kısa kodlar

- Çekirdek: `[urunler kategori="damla-kehribar" adet="4"]` ya da `[urunler kaynak="sale"]` (kaynak: `featured` varsayılan, `new`, `sale`), `[buton url="/kampanyalar"]Kampanyalar[/buton]` (url yalnızca site içi ya da https).
- Öznitelikler düz metindir (en fazla 10, 200 karakter); iç içe derinlik 3.
- İçerik sayfaları ve blog yazıları `shortcodes()` yardımcısından geçer. Bilinmeyen kısa kod olduğu gibi kalır; düz metin çıktı kaçışlanır (View/HtmlString olduğu gibi).

## Canlı önizleme

**Ayarlar → Tema → Canlı önizleme** (ya da Temalar galerisinde "Önizle"): kaydedilmemiş ayarlar ve/veya başka bir tema yalnızca o yöneticiye, imzalı ve süreli bir bağlantıyla gösterilir. Önizlemede sayfa `noindex`, üstte "Önizleme modu" çubuğu (çekirdek kancası); hiçbir şey kaydedilmez. Çıkış: `/onizleme-bitir`.

## Tema paketleri (K-086)

**Ayarlar → Temalar** (`/yonetim/ayarlar/temalar`): galeri, etkinleştir, önizle, alt tema oluştur, zip olarak indir, ayarları dışa/içe aktar (JSON), kurulu temayı sil.

- **Zip yükleme** varsayılan **kapalı**: `.env` `THEMES_ALLOW_UPLOAD=true` + **Süper Admin**. CLI: `php artisan theme:install paket.zip [--force]`.
- Paket doğrulama: tek kök klasör ya da kökte `theme.json`; izinli uzantılar `json, css, js, woff(2), png, jpg, webp, md, txt` + `theme.php` ve `*.blade.php`; gizli dosya, yol geçişi, sembolik bağlantı, 20 MB üstü reddedilir; `requires.core` uymazsa reddedilir; çekirdek tema kodu (`sade`, `zarif`…) kullanılamaz; tüm PHP/Blade `ThemeCodeScanner`'dan geçer.
- Kurulan temalar önceden derlenmiş CSS (`assets.dist`) ile gelir; `/tema-varlik/{tema}/{yol}` yalnızca kurulu temaların izinli varlıklarını sunar (`theme.json`, PHP, Blade sunulmaz).

## Komutlar

| Komut | İş |
|---|---|
| `php artisan make:theme {slug} [--parent=sade] [--name=]` | İskelet: theme.json, theme.php, CSS, lang, örnek blok |
| `php artisan theme:list` | Temalar, sürüm, üst tema, kaynak (çekirdek/kurulu), etkin |
| `php artisan theme:validate [slug]` | Manifest + kod tarayıcı (CI'da kullanılabilir) |
| `php artisan theme:hooks` | Kanca kataloğu ve şu an kayıtlı dinleyiciler |
| `php artisan theme:package {slug} [--output=]` | Zip paketi (dağıtım/yedek) |
| `php artisan theme:install {zip} [--force]` | Paketi kur |

Blade yönergeleri değişince ya da tema güncellenince: `php artisan view:clear` (dağıtım betiği zaten `optimize` çalıştırır).

## Tasarım belirteçleri

Tema CSS'i `@theme` içinde derleme varsayılanlarını tanımlar; yönetici ayarları `@themeTokens` ile basılan `:root{…}` bloğuyla bunları **yeniden derleme olmadan** ezer.

Sabit belirteç adları: `--color-background`, `--color-surface`, `--color-foreground`, `--color-muted`, `--color-border`, `--color-primary`, `--color-on-primary` (otomatik), `--color-accent`, `--color-success/warning/danger/focus`, `--font-heading`, `--font-body`, `--text-base-size`, `--radius-base`, `--radius-card`, `--radius-button`.

Tailwind sınıfları: `bg-primary`, `text-on-primary`, `bg-surface`, `text-muted`, `border-border`, `font-heading`, `rounded-card`, `rounded-button`, `bg-primary-soft`, `bg-accent-soft`. Hazır sınıflar: `.btn`, `.btn-primary`, `.btn-outline`, `.prose-store`.

## Veri sözleşmesi

Temalar modele değil `app/View/Data` nesnelerine bağlanır:

| Nesne | Nerede | İçerik |
|---|---|---|
| `ProductCard` | Ürün listeleri, `<x-theme::product-card>`, `product.card` süzgeci | ad, url, görsel (`cardSrcset`, `cardSrcsetAvif`), fiyat, eski fiyat, indirim %, "başlayan", stok, ön sipariş, rozetler, puan, `campaign` (K-089) |
| `ProductPage` | `pages/product`, `product.*` kancaları | kart + açıklama (temizlenmiş HTML), görseller, varyantlar (JSON), özellikler, breadcrumb, yorumlar, ilişkili/üst model ürünler |
| `CartTotals` | `cart.*` kancaları | ara toplam, indirimler, kargo, toplam, sonraki kademe ipucu |
| `Seo` | layout | başlık (`seo.title` süzgeci), açıklama, canonical, OG, JSON-LD, robots |

## Yeni tema yazma (hızlı yol)

1. `php artisan make:theme yeni-tema --name="Yeni Tema"` (ya da panelde "Alt tema oluştur").
2. `assets/css/theme.css` içinde `@theme { --color-primary: … }`; yalnızca değiştirmek istediğin görünümleri Sade'den kopyala.
3. Yeni alan gerekiyorsa görünümü kopyalamak yerine önce **kanca** ([HOOKS.md](HOOKS.md)) ya da **bölge** ekle.
4. `php artisan theme:validate yeni-tema` → `npm run build` → **Ayarlar → Temalar**'dan önizle, etkinleştir.
5. Dağıtmak için: CSS'i derleyip `assets.dist` ver, `php artisan theme:package yeni-tema`.

Örnek: `themes/kehribar/` — bölge (`announcement_bar`), tema bloğu (`hero-split`), kanca (`product.after_price`), süzgeç (`body.classes`), menü konumu (`social`), sayfa şablonu (`landing`), kısa kod (`vurgu`); testi `tests/Feature/Theme/KehribarThemeTest.php`.

## Betikler ve performans

- Mağaza yalnızca **Alpine** yükler (`resources/js/storefront.js`); Livewire bileşeni kullanılmaz (K-075).
- Satır içi `<script>`/`<style>` CSP nonce'u taşımalı; `onclick=` yerine Alpine.
- Ürün galerisi `productGallery` Alpine bileşeni (`resources/js/product-gallery.js`).
- Görsellerde `<picture>` + AVIF/WebP `srcset`, her `<img>` için `width`/`height` (CLS).
- Bölge çıktısı blok başına önbelleklenebilir (`cache`); anahtar tema revizyonunu içerir. Kanca/kısa kod kayıtları istek başına bellekte tutulur (dosya okuması yok, `theme.php` `require` ile bir kez).
