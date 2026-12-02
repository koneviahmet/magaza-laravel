# Faz 21 — WordPress tarzı tema sistemi (v2): uygulama planı

> Üst plan: [../PLAN.md](../PLAN.md) → Faz 21 · Durum: ✅ Tamamlandı (2026-12-01) · Ön koşul: Faz 5 tema sistemi (v1), Faz 11 menüler/sayfalar
> Kararlar: K-085 (sınırlı PHP: `theme.php`), K-086 (zip yükleme varsayılan kapalı) · Mevcut tasarım: [../THEMES.md](../THEMES.md)

## 1. Amaç

Mevcut sistem (manifest, alt tema zinciri, belirteçler, ana sayfa bölümleri) sağlam ama kapalı: tema yalnızca görünüm dosyası ezebiliyor. Hedef, WordPress'teki esnekliği **güvenlik ve performanstan ödün vermeden** sağlamak:

| WordPress kavramı | Bu sistemdeki karşılığı |
|---|---|
| `functions.php` | `theme.php` — yalnızca sunum kaydı yapan **sınırlı** API (K-085) |
| Action / filter kancaları | `Hooks` servisi + `@hook` Blade direktifi + belgeli kanca kataloğu |
| Şablon hiyerarşisi | `product-{slug}` → `product-{kategori}` → `product` … + panelden seçilen sayfa şablonları |
| Widget alanları / bloklar | Tema **bölgeleri** (header, sidebar, footer…) + `block.json` tanımlı bloklar, panelde sürükle-bırak |
| Menü konumları | `theme.json` `menus` → panelde menü ↔ konum eşleme |
| Özelleştirici (Customizer) | Panelde ayar formu + **canlı önizleme** (kaydetmeden) |
| Tema yükleme / alt tema oluşturma | Zip paketi (varsayılan kapalı, K-086), panelden alt tema üretme |
| Kısa kodlar | Güvenli `[urunler kategori="…"]` sözdizimi, blokların metin içi kullanımı |
| `add_theme_support` | `theme.json` `supports` ve `requires` (çekirdek sürümü) |

## 2. Tasarım

### 2.1 Kancalar (hooks)

```php
Hooks::addAction('product.after_price', fn (ProductPage $p) => view('theme::partials.installment-hint', ['product' => $p]), priority: 10);
Hooks::addFilter('product.card', fn (ProductCard $card) => $card->withBadge('Yeni'), priority: 20);
```

```blade
@hook('product.after_price', $product)      {{-- eylemlerin HTML çıktısı, sırayla --}}
{{ hook_filter('seo.title', $title) }}
```

- **Eylem (action):** belirli bir noktaya HTML ekler. Dönüş değeri `Htmlable|View|string|null`; düz metin **kaçışlanır** (XSS), HTML yalnızca `View`/`Htmlable` ile.
- **Süzgeç (filter):** sunum verisini değiştirir. Yalnızca `app/View/Data` nesneleri ve sunum değerleri (başlık, sınıf listesi, menü öğeleri) süzülür; **fiyat, stok, sipariş tutarı süzülemez** (iş mantığı temada olmaz).
- Kanca adları sabit katalogda (`App\Support\Hooks\HookCatalog`) ve [../HOOKS.md](../HOOKS.md)'de; bilinmeyen ada kayıt geliştirmede uyarı.
- Çekirdek sayfalarda standart noktalar: `head`, `body.open`, `body.close`, `header.before/after`, `footer.before/after`, `home.before/after`, `category.before_grid/after_grid`, `product.before_title/after_price/after_add_to_cart/tabs/after_summary`, `cart.before_totals/after_totals`, `checkout.before_summary`, `account.menu`, `order.thank_you`.
- Performans: kayıtlar istek başına bir kez; boş kanca maliyeti ~ dizi araması. Kanca başına süre ölçümü geliştirme araç çubuğunda.

### 2.2 `theme.php` — sınırlı PHP (K-085)

```php
<?php // themes/zarif/theme.php
use App\Support\Theme\ThemeContext;

return function (ThemeContext $theme): void {
    $theme->action('product.after_price', 'partials.installment-hint');
    $theme->filter('body.classes', fn (array $c) => [...$c, 'zarif']);
    $theme->composer('partials.header', fn ($view) => $view->with('tagline', theme_setting('header.tagline')));
    $theme->shortcode('vurgu', fn (array $a, string $content) => view('theme::shortcodes.vurgu', compact('content')));
};
```

- Tema yalnızca `ThemeContext` üzerinden kayıt yapar (kanca, view composer, blok, kısa kod, menü konumu, görüntü boyutu). Uygulama konteynerine, veritabanına, Action'lara erişimi yoktur.
- **Kod tarayıcı** (`ThemeCodeScanner`, PHP token tabanlı): `themes/**.php` ve `*.blade.php` içinde yasak olanlar — `DB::`, `Schema::`, Eloquent yazma çağrıları (`->save(`, `::create(`, `->delete(`, `->update(`), `App\Domain\*\Actions`, `Http::`, `Storage::`, `file_put_contents`, `exec`/`shell_exec`/`system`/`proc_open`/`eval`, `env(`, `config([`, `$_GET/$_POST`, `@php` bloklarında aynı kurallar. Hem mimari testinde (depodaki temalar) hem zip yüklemede çalışır.
- CLAUDE.md kuralı güncellenir: "Temalar yalnızca sunum içerir; PHP yalnızca `theme.php` ile `ThemeContext` üzerinden kayıt yapar."

### 2.3 Şablon hiyerarşisi

`ThemeView::first([...])` ilk var olan görünümü seçer (önbellekli):

| Sayfa | Arama sırası |
|---|---|
| Ürün | `templates.product-{slug}` → `templates.product-cat-{birincil kategori slug}` → `pages.product` |
| Kategori | `templates.category-{slug}` → `templates.category-{üst kategori slug}` → `pages.category` |
| Marka | `templates.brand-{slug}` → `pages.category` |
| İçerik sayfası | panelde seçilen şablon `templates.page-{şablon}` → `templates.page-{slug}` → `pages.content-page` |
| Blog yazısı | `templates.post-{kategori}` → `pages.blog-post` |

`theme.json` → `"templates": {"page": {"landing": "Açılış sayfası (tam genişlik)", "sss": "SSS"}}`; panel sayfa formunda "Şablon" seçimi (yalnızca aktif zincirdeki şablonlar).

### 2.4 Bölgeler ve bloklar (widget alanları + blok düzenleyici)

- **Bölge:** temanın yerleşimindeki doldurulabilir alan. `theme.json` → `"regions": {"header_top": "Üst şerit", "shop_sidebar": "Mağaza kenar çubuğu", "footer_1": "Alt bilgi 1", …, "product_below": "Ürün altı"}`. Görünümde `@region('shop_sidebar')`.
- **Blok:** `blocks/{tip}/block.json` (ad, simge, ayar şeması, izinli bölgeler, önbellek süresi) + `view.blade.php`. Çekirdek bloklar `resources/blocks/`, temaya özel bloklar `themes/{tema}/blocks/`.
- **Çekirdek blok kütüphanesi:** zengin metin, görsel/banner, **slider**, ürün ızgarası (kategori/etiket/öne çıkan/yeni/indirimli sorgu), kategori listesi, marka şeridi, **bülten**, menü, sosyal bağlantılar, güven unsurları, geri sayım (kampanya bitişi), video (YouTube/Vimeo), müşteri yorumları, SSS (akordeon + JSON-LD), boşluk/ayırıcı, özel HTML (**yalnızca Süper Admin, temizlenmiş**).
- **Ayar şeması → Filament formu** otomatik (color, text, textarea, richtext, image, url, select, toggle, number, product/category seçici, repeater). Değerler şemaya göre doğrulanır ve beyaz listeden geçer (v1 kuralı).
- **Görünürlük koşulları:** cihaz (mobil/masaüstü), oturum (misafir/üye), tarih aralığı, sayfa türü.
- **Ana sayfa = blok düzeni.** v1 "ana sayfa bölümleri" otomatik bloklara taşınır (veri migration'ı). İçerik sayfaları da istenirse blok düzeniyle kurulur (Filament Builder).
- **Performans:** blok çıktısı `(blok, ayar özeti, tema revizyonu)` anahtarıyla önbelleklenir; ürün/kategori/fiyat değişince etiketli önbellek temizlenir. Ana sayfa sorgu bütçesi testi blok sayısından bağımsız kalmalı.

### 2.5 Menü konumları

`theme.json` → `"menus": {"primary": "Ana menü", "footer": "Alt menü", "mobile": "Mobil menü"}`. Panelde **Görünüm → Menüler**: mevcut `Menu` kayıtları konumlara atanır. Görünümde `theme_menu('primary')` (önbellekli ağaç). Konum boşsa tema kendi varsayılanını gösterir (bugünkü kategori ağacı).

### 2.6 Özelleştirici ve canlı önizleme

- Panel **Görünüm → Özelleştir**: solda ayar grupları (renkler, yazı tipleri, düzen, üst bilgi, alt bilgi, bölgeler, menüler), sağda mağazanın **iframe önizlemesi**, cihaz genişliği düğmeleri.
- Değişiklikler kaydedilmeden **taslak** olarak önbellekte (yönetici başına, 1 saat) tutulur; önizleme imzalı, süreli `?onizleme=<anahtar>` ile yalnızca o yöneticiye taslağı uygular (`ThemeManager::activate` + taslak değerler). "Yayınla" taslağı ayarlara yazar, revizyonu artırır.
- Etkinleştirmeden önce başka bir temayı **canlı önizleme** (WordPress "Live Preview").
- CSP: önizleme iframe'i yalnızca aynı köken (`frame-ancestors 'self'` önizleme yanıtında).

### 2.7 Tema paketleri, yükleme ve galeri (K-086)

- **Konumlar:** çekirdek temalar `themes/` (depoda, Vite ile derlenir). Yüklenen/üretilen temalar **`storage/app/themes/`** (paylaşılan klasör — dağıtımda kaybolmaz). `ThemeRepository` iki konumu da tarar; aynı slug'da çekirdek kazanır.
- **Varlıklar:** yüklenen tema **önceden derlenmiş** CSS/JS getirir (`dist/`); `public/themes/{slug}` yayın bağlantısı (`theme:publish-assets`), dosya adlarında içerik özeti (önbellek kırma). Çekirdek temalar Vite'ta kalır.
- **`theme.json` eklemeleri:** `requires.core` (semver aralığı), `supports` (`["mega-menu", "quick-view", "wishlist"]`), `screenshot`, `regions`, `menus`, `templates`, `blocks`.
- **Zip yükleme:** yalnızca Süper Admin + `.env` `THEMES_ALLOW_UPLOAD=true` (varsayılan kapalı). Denetimler: boyut (≤ 20 MB, ≤ 2.000 dosya), yol geçişi/sembolik bağlantı reddi, dosya türü beyaz listesi (`theme.json`, `theme.php`, `*.blade.php`, `css/js/woff2/png/jpg/webp/svg(temizlenmiş)/json`), manifest doğrulaması, `requires.core`, **kod tarayıcı**, slug çakışması. Önce geçici klasöre açılır, tümü geçerse atomik taşınır. Etkinlik kaydına yazılır.
- **Galeri:** ekran görüntüsü, ad, sürüm, yazar, gereksinim uyumu; düğmeler: Önizle, Etkinleştir, Alt tema oluştur, Dışa aktar (zip), Sil (etkin ve çekirdek tema silinemez).
- **Alt tema oluştur:** panelden ad girilir → `storage/app/themes/{slug}` içinde `theme.json` (`parent`), boş `views/`, ayarlar üst temadan kopyalanabilir.
- **Ayar dışa/içe aktarma:** tema ayarları + blok düzeni + menü atamaları JSON olarak (siteler arası taşıma).

### 2.8 Kısa kodlar

`[urunler kategori="damla-kehribar" adet="4"]`, `[buton url="/kampanyalar"]Kampanyalar[/buton]` — zengin metin içinde. Ayrıştırıcı yalnızca kayıtlı adları işler, öznitelikler şemaya göre doğrulanır, iç içe derinlik sınırı 3, çıktı önbellekli. Bilinmeyen kısa kod olduğu gibi (kaçışlanmış) kalır.

### 2.9 Komutlar

`make:theme {slug} --parent=sade [--with=views,blocks]`, `theme:list`, `theme:validate {slug?}` (manifest + kod tarayıcı + eksik görünüm raporu), `theme:package {slug}` (derler, zip), `theme:install {zip}`, `theme:publish-assets`, `theme:hooks` (kanca kataloğu ve kayıtlı dinleyiciler).

## 3. Uygulama adımları

| # | İş | Not |
|---|---|---|
| 21.1 | **Kanca sistemi:** `Hooks`, `HookCatalog`, `@hook`, `hook_filter()`, kaçış kuralları; çekirdek görünümlere standart kanca noktaları | Birim + görünüm testleri |
| 21.2 | **`theme.php` + `ThemeContext` + `ThemeCodeScanner`** ve mimari testi; CLAUDE.md kural güncellemesi | Yasak çağrı örnekleriyle testler |
| 21.3 | **Şablon hiyerarşisi** + panelde sayfa şablonu seçimi (`pages.template` kolonu) | Hiyerarşi testleri |
| 21.4 | **Menü konumları** + panel eşleme ekranı + `theme_menu()` | |
| 21.5 | **Blok altyapısı:** `block.json` keşfi, şema → form, doğrulama, görünürlük koşulları, önbellek; bölge kayıtları ve `@region` | Şema doğrulama testleri |
| 21.6 | **Çekirdek blok kütüphanesi** (slider, banner, bülten, ürün ızgarası, SSS, geri sayım…) ve v1 bölümlerinin bloklara **veri taşıması** | Görsel kontrol + sorgu bütçesi |
| 21.7 | **Panel: Görünüm menüsü** (Temalar galerisi, Özelleştir, Bölgeler/Bloklar, Menüler) — mevcut "Ayarlar → Tema" buraya taşınır | Panel testleri |
| 21.8 | **Canlı önizleme** (taslak ayarlar, imzalı önizleme, başka tema önizleme) | Yetki + imza testleri |
| 21.9 | **Paketler:** ikinci tema konumu (`storage/app/themes`), derlenmiş varlık yayını, `theme:package/install`, zip yükleme (bayrak arkasında), alt tema oluşturma, ayar dışa/içe aktarma | Kötü niyetli zip testleri |
| 21.10 | **Kısa kodlar** | Ayrıştırıcı güvenlik testleri |
| 21.11 | **Komutlar** (`make:theme`, `theme:list`, `theme:validate`, `theme:hooks`) + Sade/Zarif'e ekran görüntüleri | |
| 21.12 | **Örnek: üçüncü tema** yalnızca yeni sistemle (bölgeler, bloklar, `theme.php`, şablon) yazılır — sistemin yeterliliğinin kanıtı | Uçtan uca |
| 21.13 | Dokümanlar (THEMES.md baştan, HOOKS.md, tema yazarı rehberi), güvenlik incelemesi, performans ölçümü, `composer ci` | |

## 4. Geriye uyumluluk

- v1 `theme.json` alanları aynen geçerli; yeni alanlar isteğe bağlı. Sade/Zarif bozulmadan çalışır.
- `ThemeSettings::layouts` (ana sayfa bölümleri) bir kerelik migration ile blok düzenine çevrilir; v1 bölüm görünümleri blok görünümü olarak sarılır.
- `sites/{kod}/views` ezmeleri zincirin başında kalır.

## 5. Güvenlik ve performans kabulü

1. Depodaki tüm temalar ve her yüklenen paket kod tarayıcıdan geçiyor; yasak çağrı içeren paket reddediliyor (testli).
2. Kancalarda düz metin kaçışlanıyor; özel HTML bloğu yalnızca Süper Admin ve temizlenmiş.
3. Zip yükleme bayrak kapalıyken uç yok (404), açıkken yalnızca Süper Admin; tüm işlemler etkinlik kaydında.
4. Ana sayfa, kategori, ürün sorgu bütçeleri (Faz 15) blok sistemiyle de geçiyor; TTFB farkı ±%10 içinde.
5. Önizleme yalnızca imzalı + yetkili oturumla; taslak başka ziyaretçiye görünmüyor.

## 6. Kabul kriterleri

1. Yeni bir tema; kod çekirdeğe dokunmadan bölge, blok, menü konumu, sayfa şablonu, kanca ve kısa kod ekleyebiliyor (21.12 örnek teması).
2. Panelden: tema önizleme/etkinleştirme, canlı özelleştirme, blokları bölgelere sürükleme, menü konumu atama, alt tema oluşturma; (bayrak açıksa) zip yükleme.
3. Sade ve Zarif görünüm ve davranış olarak değişmeden çalışıyor.
4. `composer ci` temiz; dokümanlar güncel.
