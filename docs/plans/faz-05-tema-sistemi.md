# Faz 5 — Tema Sistemi ve Varsayılan Tema: Uygulama Planı

> Üst plan: [PLAN.md](../PLAN.md#faz-5--tema-sistemi-ve-varsayılan-tema) · Tasarım özeti: [THEMES.md](../THEMES.md) · Mimari: [ARCHITECTURE.md](../ARCHITECTURE.md) · Kararlar: [DECISIONS.md](../DECISIONS.md)
> Durum: **Taslak (onay bekliyor)** · Hazırlanma: 2026-11-29
> Yığın: Laravel 13 · Blade · Livewire 4 · Alpine (Livewire ile gelir) · Tailwind CSS 4 · Vite 8 · spatie/laravel-settings · Filament (Faz 3)

---

## 1. Amaç ve kapsam

### Amaç

1. Her site yönetim panelinden **tema seçebilsin**; renk, yazı tipi, köşe yuvarlaklığı, düzen seçeneklerini **kod yazmadan** değiştirebilsin.
2. Ana sayfa, sürükle-bırak ile sıralanan **bölümlerden (section)** oluşsun; her bölümün kendi ayar şeması olsun; değişiklikler yayına almadan önce **canlı önizlenebilsin**.
3. Yeni tema yazmak ucuz olsun: tema yalnızca değiştirdiği dosyaları içerir, gerisi **parent → Sade** zincirinden gelir.
4. Temalar **yalnızca sunum** içerir (CLAUDE.md kuralı): veri, tema-bağımsız view-model (DTO) sözleşmesi üzerinden gelir; iş mantığı `app/Domain/*/Actions` ve `app/Livewire` içinde kalır.
5. Varsayılan tema **"Sade"** tüm mağaza sayfalarını kapsar; ikinci tema **"Zarif"** sistemin gerçekten çalıştığını (kısmi override + parent fallback) kanıtlar.

### Kapsam içi

- `App\Support\Theme` altında `ThemeManager`, manifest okuma/doğrulama, view/component/çeviri zinciri, `ThemeSettings`, tasarım belirteci (token) derleyicisi.
- Tema başına Vite girişleri ve `@themeAssets` kullanımı.
- Bölüm tabanlı ana sayfa: veri modeli, bölüm kayıt defteri (registry), render akışı, Filament düzenleyici, taslak/yayın ve önizleme.
- Sade temanın tüm sayfa ve bileşenleri (sepet/checkout/hesabım için **görünüm kabukları**; iş mantığı Faz 6/9'da).
- Zarif temanın tasarım yönü ve kısmi override'ları.
- Erişilebilirlik (WCAG 2.2 AA) ve performans (Core Web Vitals) kuralları, testler.

### Kapsam dışı (ilgili faza bırakılır)

| Konu | Faz |
|---|---|
| Sepet servisi, fiyat/stok yeniden doğrulama | 6 |
| Checkout adımlarının iş mantığı, ödeme | 6–7 |
| Hesabım iş mantığı (sipariş geçmişi, adres CRUD) | 9 |
| Blog/sayfa içerik modelleri, menü yönetimi, SEO meta üretimi | 11 (Faz 5 yalnızca menü okuma sözleşmesini ve şablonları tanımlar) |
| Meilisearch araması | 15 / Faz 4 sonrası |
| Tema pazar yeri / zip ile tema yükleme | Kapsam dışı (güvenlik — bkz. açık sorular) |

### Ön koşullar

- **Faz 2:** `spatie/laravel-settings` (mevcut: `GeneralSettings`, `CommerceSettings`, `SeoSettings`, `MailSettings`), medialibrary, `Money`, `Store` sınıfı — mevcut.
- **Faz 3:** Filament kurulu olmalı (şu an `composer.json`'da yok). Admin ekranları (tema seçimi, bölüm düzenleyici) Faz 3 bitmeden yapılamaz; ön yüz kısmı Filament'ten bağımsız ilerleyebilir.
- **Faz 4:** Katalog modelleri. Faz 4 tamamlanmadan önyüz, sözleşmeye uyan **sahte (fake) veri sağlayıcılarıyla** geliştirilebilir (bkz. §5.4).

---

## 2. ThemeManager mimarisi

### 2.1 Klasör yerleşimi

```
app/Support/Theme/
  ThemeManager.php              # Tek giriş noktası (singleton)
  Theme.php                     # Değer nesnesi: slug, name, version, parent, path, manifest
  ThemeRepository.php           # Keşif + önbellek (bootstrap/cache/themes.php)
  ManifestValidator.php         # theme.json → JSON Schema doğrulaması
  ThemeServiceProvider.php      # Kayıt: view, component, çeviri, Blade direktifleri
  Tokens/
    TokenCompiler.php           # ayar değerleri → CSS değişkenleri
    TokenSanitizer.php          # tip bazlı temizlik (renk, font allowlist, enum)
  Settings/
    SettingDefinition.php       # theme.json "settings" alanının tipli hali
    SettingTypes/*.php          # color, font, select, toggle, range, text, image, ...
  Sections/
    SectionRegistry.php
    SectionType.php             # arayüz
    Types/*.php                 # Hero, CategoryShowcase, FeaturedProducts, Banner, RichText, Newsletter, Slider
    SectionRenderer.php
  Preview/
    PreviewContext.php          # istek başına tema/taslak ezmesi
    PreviewMiddleware.php
  Console/
    ThemeListCommand.php        # theme:list
    ThemeValidateCommand.php    # theme:validate {slug?}
    ThemeCacheCommand.php       # theme:cache / theme:clear
    MakeThemeCommand.php        # make:theme {slug} --parent=sade
app/Settings/ThemeSettings.php
themes/
  theme.schema.json             # Manifest JSON Schema (draft 2020-12)
  sade/ ...
  zarif/ ...
```

`ThemeServiceProvider`, `bootstrap/providers.php` içinde **`SiteServiceProvider`'dan önce** kaydedilir; site katmanı (sites/{code}/views) ThemeManager tarafından zincirin başına eklenir, böylece `SiteServiceProvider` yalnızca `bootstrap.php` ve `lang/*.json` ile ilgilenmeye devam eder (docblock'taki "Faz 5'te tema yöneticisine bağlanacak" notu kapatılır).

### 2.2 Tema keşfi

1. `ThemeRepository::all()` → `themes/*/theme.json` dosyalarını tarar (`glob`), her birini `ManifestValidator` ile doğrular, `Theme` nesnesi üretir.
2. Sonuç **`bootstrap/cache/themes.php`** dosyasına PHP dizisi olarak yazılır (`theme:cache`, `optimize` komutuna `optimizes()` ile bağlanır). Üretimde dosya sistemi taraması yapılmaz.
3. Yerelde (`app()->isLocal()`) önbellek dosyası yoksa her istekte tarama yapılır (manifest değişince anında görünür).
4. Geçersiz manifest: yerelde **istisna** (`InvalidThemeManifest`, hangi alanın neden hatalı olduğu mesajda), üretimde tema listeden düşürülür + `Log::error` (site çökmez, Sade'ye düşer).
5. Döngüsel parent (`zarif → x → zarif`) ve var olmayan parent keşif sırasında reddedilir.
6. Slug kuralı: `^[a-z][a-z0-9-]{1,31}$`, klasör adıyla aynı olmak zorunda (yol enjeksiyonu engeli).

### 2.3 Aktif tema çözümleme sırası

```
PreviewContext (imzalı önizleme isteği, yalnızca yetkili admin)
  → ThemeSettings::$active (veritabanı, admin panelden)
  → config('store.theme')  (.env STORE_THEME)
  → 'sade' (sabit son yedek)
```

Her adımda tema keşfedilmemiş/geçersizse bir sonrakine düşülür. `Store::theme()` artık `ThemeManager::active()->slug` döndürür (mevcut "Faz 5'te ThemeSettings'ten okunacak" yorumu kaldırılır).

### 2.4 `theme.json` şeması

Örnek (Zarif):

```json
{
  "$schema": "../theme.schema.json",
  "name": "Zarif",
  "slug": "zarif",
  "version": "1.0.0",
  "parent": "sade",
  "description": "Klasik ve lüks görünüm",
  "author": "Çekirdek ekip",
  "requires": { "core": "^1.0" },
  "screenshot": "screenshot.webp",
  "assets": {
    "css": "assets/css/theme.css",
    "js": "assets/js/theme.js"
  },
  "fonts": [
    { "family": "Cormorant Garamond", "weights": [500, 600], "styles": ["normal", "italic"], "role": "heading" },
    { "family": "Inter", "weights": [400, 500, 600], "role": "body" }
  ],
  "settings": {
    "colors": {
      "label": "Renkler",
      "fields": {
        "primary":    { "type": "color", "default": "#5B3A22", "label": "Ana renk", "token": "--color-primary", "contrast_with": "background" },
        "accent":     { "type": "color", "default": "#7D5F1E", "label": "Vurgu rengi", "token": "--color-accent", "contrast_with": "background" },
        "background": { "type": "color", "default": "#FBF8F3", "label": "Arka plan", "token": "--color-background" }
      }
    },
    "typography": {
      "label": "Yazı tipleri",
      "fields": {
        "heading_font": { "type": "font", "default": "Cormorant Garamond", "token": "--font-heading" },
        "body_font":    { "type": "font", "default": "Inter", "token": "--font-body" },
        "base_size":    { "type": "range", "min": 15, "max": 18, "step": 1, "unit": "px", "default": 16, "token": "--text-base-size" }
      }
    },
    "layout": {
      "label": "Düzen",
      "fields": {
        "radius":       { "type": "select", "options": ["none", "sm", "md", "lg"], "default": "sm", "token": "--radius-base", "map": { "none": "0", "sm": "0.125rem", "md": "0.375rem", "lg": "0.75rem" } },
        "product_grid": { "type": "select", "options": [2, 3, 4], "default": 4 },
        "header_style": { "type": "select", "options": ["centered", "left"], "default": "centered" },
        "sticky_header": { "type": "toggle", "default": true }
      }
    }
  },
  "sections": {
    "home": ["hero", "slider", "category-showcase", "featured-products", "banner", "rich-text", "newsletter"]
  },
  "default_layout": {
    "home": [
      { "type": "hero", "settings": { "height": "large" } },
      { "type": "category-showcase", "settings": { "columns": 3 } },
      { "type": "featured-products", "settings": { "source": "bestsellers", "limit": 8 } },
      { "type": "newsletter", "settings": {} }
    ]
  }
}
```

**Kurallar:**

- `settings` alanında **iki katman** vardır: `group → fields`. Grup başlıkları Filament'te `Section` olur.
- Alt tema, parent'ın `settings`'ini **derin birleştirir (deep merge)**: aynı anahtar → alt tema kazanır; `"fields": { "x": null }` ile parent alanı kaldırılabilir.
- `token` taşıyan alanlar CSS değişkenine dönüşür; taşımayanlar yalnızca Blade'de `theme_setting('layout.product_grid')` ile okunur.
- `fonts` listesi, temanın **derleme anında self-host ettiği** yazı tiplerinin allowlist'idir; `font` tipindeki alanlar yalnızca bu listeden (zincir dahil) seçim yapabilir.
- `sections.home` desteklenen bölüm tiplerinin listesidir; liste dışındaki tip admin'de görünmez, render sırasında atlanır.

**JSON Schema doğrulaması (`themes/theme.schema.json`):**

- Kütüphane: `opis/json-schema` (draft 2020-12, ayrıntılı hata yolu verir). Alternatif: `justinrainbow/json-schema`. → **Karar kaydı K-0xx** açılacak.
- Şemada: zorunlu alanlar (`name`, `slug`, `version` semver deseni), `parent` deseni, `settings.*.fields.*` için `type` enum'u ve tipe göre koşullu zorunluluk (`if/then`: `select` → `options` zorunlu ve `default ∈ options`; `range` → `min/max`), `token` deseni `^--[a-z][a-z0-9-]*$`, `additionalProperties: false` (yazım hatalarını yakalamak için).
- Şemanın ifade edemediği **anlamsal** kurallar `ManifestValidator` içinde PHP ile: `default ∈ options`, `font default ∈ fonts zinciri`, parent var mı/döngü var mı, `sections.home ⊆ SectionRegistry`, `assets.*` dosyaları mevcut mu.
- `$schema` referansı sayesinde editörlerde (VS Code/PhpStorm) otomatik tamamlama ve anlık hata gösterimi gelir.

### 2.5 Fallback zinciri ve view çözümleme

Zincir (öncelik sırasıyla):

```
1. sites/{STORE_CODE}/views          (siteye özel override, varsa)
2. themes/{aktif}/views
3. themes/{parent}/views             (zincir boyunca tekrar: parent'ın parent'ı …)
4. themes/sade/views                 (her zaman en sonda, tekrar edilmez)
```

`ThemeManager::viewPaths(): list<string>` bu listeyi var olan klasörlerle üretir (tekilleştirilmiş).

**Kayıt (ThemeServiceProvider::boot, istek başında bir kez):**

| Ne | Nasıl | Kullanım |
|---|---|---|
| View namespace | `View::replaceNamespace('theme', $paths)` | `view('theme::pages.home')` |
| Anonim Blade bileşenleri | zincirdeki **her** yol için `Blade::anonymousComponentPath("$path/components", 'theme')` (eklenme sırası = öncelik) | `<x-theme::product-card :product="$p" />` |
| Hata sayfaları | `View::prependNamespace('errors', "$path/errors")` (zincirin tersten eklenmesiyle doğru öncelik) | Laravel'in 404/500 render'ı |
| Sayfalama görünümleri | `Paginator::defaultView('theme::partials.pagination')` | `$products->links()` |
| Livewire görünümleri | Livewire sınıfları `app/Livewire` içinde, `render()` → `view('theme::livewire.cart-drawer')` | tema-bağımsız mantık |

Kurallar:

- Mağaza önyüzü **yalnızca `theme::` namespace'i** kullanır; global `resources/views` mağaza şablonu barındırmaz (yalnızca e-posta/PDF/Filament gibi tema dışı görünümler).
- Derlenmiş Blade önbelleği tam dosya yoluna göre anahtarlandığı için temalar arasında çakışma olmaz; `view:cache` tüm temaları derler.
- Önizleme veya testte tema değişirse `ThemeManager::activate($slug)` namespace'leri ve anonim bileşen yollarını **sıfırlayıp yeniden kaydeder** (`FileViewFinder::flush()` dahil). Anonim bileşen yollarını sıfırlama için `BladeCompiler`'da public API olmadığından küçük bir `ThemeComponentResolver` (prefix `theme` için `ComponentTagCompiler` öncesi çözümleme yapan kayıt) yazılması değerlendirilir — **Adım 2'de spike** (bkz. §8).
- `@themeInclude('partials.x')` gibi özel direktif gerekmez; `@include('theme::partials.x')` yeterli.
- Zincirde hiçbir yerde bulunamayan view → standart `InvalidArgumentException` (testlerle yakalanır; Sade tam kapsamlı olduğu için üretimde beklenmez).

### 2.6 Çeviri

- Tema metinleri **JSON çeviri** olarak tutulur: `themes/{slug}/lang/{locale}.json` (anahtar = Türkçe kaynak metin, mevcut proje alışkanlığıyla uyumlu: `sites/{code}/lang/*.json`).
- `Translator::addJsonPath()` ile ekleme sırası: `themes/sade/lang` → parent'lar → aktif tema → `sites/{code}/lang` (sonra eklenen kazanır; site her zaman en üstte). `SiteServiceProvider` mevcut `addJsonPath` çağrısını koruduğundan, ThemeServiceProvider'ın ondan **önce** çalışması yeterli.
- PHP grup dosyaları (`theme::messages.x`) **kullanılmaz**: Laravel namespace başına tek yol tuttuğu için zincirlenemez.
- Ürün/kategori içerikleri temadan değil `spatie/laravel-translatable` alanlarından gelir; tema yalnızca arayüz metni çevirir.
- Kural: Blade'de çıplak metin yok, her zaman `__('Sepete ekle')`. Pest testi tema JSON'larında `tr.json` anahtar setinin Sade ile tutarlılığını kontrol eder (eksik anahtar uyarısı).

### 2.7 `ThemeSettings` (spatie/laravel-settings)

```php
final class ThemeSettings extends Settings
{
    /** Aktif tema slug'ı; null ise config('store.theme'). */
    public ?string $active = null;

    /**
     * Tema başına kayıtlı değerler; tema değiştirilince eski temanın ayarları kaybolmaz.
     * @var array<string, array<string, mixed>>  slug => ['colors.primary' => '#5B3A22', ...]
     */
    public array $values = [];

    /** Değer değişince artırılır; CSS/HTML önbellek anahtarına girer. */
    public int $revision = 1;

    public static function group(): string { return 'theme'; }
}
```

- Migration: `database/settings/2026_xx_xx_create_theme_settings.php` (`active` = `config('store.theme')`, `values` = `[]`).
- Okuma: `ThemeManager::setting('layout.product_grid')` → `values[aktif][key]` → manifest zinciri `default` → `null`. Blade yardımcısı: `theme_setting('layout.product_grid')`.
- Yazma yalnızca `App\Domain\Content\Actions\UpdateThemeSettingsAction` ile (Filament formu bunu çağırır): değerleri `TokenSanitizer` ile doğrular, `revision++`, ilgili önbellekleri temizler, `activity()` ile denetim izine yazar.
- Logo/favicon **`GeneralSettings`'te kalır** (temadan bağımsız marka varlığı); tema yalnızca `logo_height`, `header_style` gibi sunum ayarlarını tutar.
- Settings önbelleği spatie'nin kendi cache'i ile (`settings.cache.enabled = true`, Redis).

### 2.8 Tasarım belirteçleri → CSS değişkenleri

**Akış:**

```
theme.json defaults ─┐
ThemeSettings.values ┴─► TokenSanitizer ─► TokenCompiler ─► ":root{--color-primary:#5B3A22;…}"
                                                    │
                                    Cache::rememberForever("theme-css:{slug}:{revision}")
                                                    │
                               layouts/app.blade.php → @themeTokens (<style nonce> içinde)
```

**TokenSanitizer kuralları (CSS enjeksiyonuna karşı, beyaz liste yaklaşımı):**

| Tip | Kabul | Çıktı |
|---|---|---|
| `color` | `^#[0-9a-fA-F]{6}$` (8 haneli alfa isteğe bağlı) | aynen |
| `font` | yalnızca `fonts` allowlist'indeki aile adı | `'Cormorant Garamond', <fallback stack>` |
| `select` | yalnızca `options` içindeki değer; `map` varsa eşlenmiş değer | eşlenmiş değer |
| `range` | sayı, `min ≤ x ≤ max`, `step` uyumlu | `x + unit` |
| `toggle` | bool | token üretmez (yalnızca Blade) |
| `text`/`textarea`/`image` | token **üretemez** (şema bunu yasaklar) | — |

- Geçersiz değer → sessizce manifest default'una düşülür + uyarı logu; asla ham değer basılmaz.
- **Türetilmiş belirteçler** (hover, yumuşak arka plan, kenarlık) runtime'da hesaplanmaz; CSS'te `color-mix()` ile türetilir (bkz. 2.9) → yönetici tek renk seçer, tonlar otomatik.
- **Kontrast koruması:** `contrast_with` taşıyan renk alanları için `UpdateThemeSettingsAction` WCAG kontrast oranını hesaplar; < 4.5:1 ise Filament formunda **uyarı** (kaydetmeyi engellemez, açık soru §10.3) gösterilir. Ayrıca `--color-on-primary` (buton yazısı) TokenCompiler'da parlaklığa göre `#fff`/`#000` olarak otomatik seçilir.
- CSP: Faz 14'te nonce tabanlı CSP gelecek; `<style>` etiketi şimdiden `nonce="{{ Vite::cspNonce() }}"` ile basılır.

**Belirteç sözlüğü (tüm temalar için sabit isimler — tema sözleşmesinin parçası):**

| Grup | Değişkenler |
|---|---|
| Renk | `--color-background`, `--color-surface`, `--color-foreground`, `--color-muted`, `--color-border`, `--color-primary`, `--color-on-primary`, `--color-accent`, `--color-success`, `--color-warning`, `--color-danger`, `--color-focus` |
| Tipografi | `--font-heading`, `--font-body`, `--text-base-size`, `--leading-body`, `--tracking-heading` |
| Şekil | `--radius-base`, `--radius-card`, `--radius-button`, `--border-width` |
| Düzen | `--container-max`, `--gutter`, `--header-height` |
| Hareket | `--duration-fast`, `--duration-base` (`prefers-reduced-motion` → 0ms) |

### 2.9 Tailwind 4 `@theme` entegrasyonu

Tailwind 4'te `@theme` içinde tanımlanan değişkenler hem `:root` değişkeni olarak (`@layer theme` içinde) üretilir hem de yardımcı sınıfları (`bg-primary`, `font-heading`, `rounded-card`) oluşturur. Runtime'da basılan **katmansız (unlayered)** `<style>:root{…}</style>` kuralı, cascade layer kuralları gereği `@layer theme` içindeki değerleri **sıra fark etmeksizin ezer**. Böylece:

- Derleme anındaki varsayılanlar `@theme` bloğunda durur (JS/ayar olmadan da sayfa doğru görünür; FOUC yok).
- Admin değişikliği yalnızca küçük bir `<style>` bloğu değiştirir; **CSS yeniden derlenmez**.

Ortak çekirdek dosya: `resources/css/theme-core.css` (tüm temalar import eder):

```css
/* resources/css/theme-core.css */
@import 'tailwindcss';

/* Tema-bağımsız Livewire/çekirdek görünümleri ve sayfalama */
@source '../../app/Livewire';
@source '../../vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php';

@theme {
  --color-*: initial;                 /* Tailwind varsayılan paletini kapat: tema sözlüğü dışı renk yok */
  --color-background: #ffffff;
  --color-surface: #f9fafb;
  --color-foreground: #111827;
  --color-muted: #4b5563;
  --color-border: #e5e7eb;
  --color-primary: #1f2937;
  --color-on-primary: #ffffff;
  --color-accent: #b45309;
  --color-focus: #2563eb;
  --color-success: #15803d;
  --color-warning: #a16207;
  --color-danger: #b91c1c;
  --color-white: #fff;
  --color-black: #000;
  --color-transparent: transparent;

  --font-heading: var(--font-body);
  --font-body: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif;

  --radius-base: 0.375rem;
  --radius-card: calc(var(--radius-base) * 1.5);
  --radius-button: var(--radius-base);
}

/* Türetilmiş tonlar: runtime'da değişen kaynağa bağlı kalsın diye inline */
@theme inline {
  --color-primary-soft: color-mix(in oklab, var(--color-primary) 10%, var(--color-background));
  --color-primary-hover: color-mix(in oklab, var(--color-primary) 85%, black);
  --color-accent-soft: color-mix(in oklab, var(--color-accent) 12%, var(--color-background));
}

@layer base {
  html { font-family: var(--font-body); font-size: var(--text-base-size, 16px); background: var(--color-background); color: var(--color-foreground); }
  h1, h2, h3, h4 { font-family: var(--font-heading); }
  :focus-visible { outline: 2px solid var(--color-focus); outline-offset: 2px; }
  @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation-duration: 0.01ms !important; transition-duration: 0.01ms !important; scroll-behavior: auto !important; } }
}
```

Tema girişi:

```css
/* themes/zarif/assets/css/theme.css */
@import '../../../../resources/css/theme-core.css';
@import '../../../sade/assets/css/components.css';   /* parent'ın bileşen katmanı (gerekiyorsa) */

@source '../../views';           /* kendi görünümleri */
@source '../../../sade/views';   /* fallback ile render edilen parent görünümleri — ZORUNLU */
@source '../../../../sites/*/views';

@theme {
  --color-background: #fbf8f3;
  --color-primary: #5b3a22;
  --font-heading: 'Cormorant Garamond', 'Times New Roman', serif;
  --font-body: 'Inter', ui-sans-serif, system-ui, sans-serif;
  --radius-base: 0.125rem;
}
```

- **`@source` kuralı:** bir tema, parent zincirindeki tüm `views` klasörlerini taramalı; aksi halde fallback ile gelen Sade görünümlerindeki sınıflar CSS'e girmez. `make:theme` bu satırları otomatik üretir; `theme:validate` CSS girişinde parent `@source`'larının eksik olduğunu uyarır.
- Yalnızca sözlükteki renk adları kullanılır (`--color-*: initial`); `bg-red-500` gibi sabit renk sınıfı tema kontrolünü deler, Pint benzeri bir **Blade lint testi** bunları yakalar (§9).
- Mevcut `resources/css/app.css` tema dışı sayfalar (`status.blade.php`) için kalır; mağaza önyüzü onu kullanmaz.

---

## 3. Vite'da tema başına build stratejisi

### 3.1 Değerlendirilen seçenekler

| Seçenek | Artı | Eksi |
|---|---|---|
| **A. Tek Vite çalıştırması, çoklu input, tek manifest** | Tek `npm run build`/`dev`; HMR tüm temalar için çalışır; laravel-vite-plugin'in varsayılan akışı; `@vite` direkt çalışır | Tüm temalar her build'de derlenir (2–3 tema için önemsiz) |
| B. Tema başına ayrı Vite çalıştırması (`THEME=zarif vite build`, `buildDirectory: build/themes/zarif`) | Tam izolasyon, ayrı manifest | N kez build; dev sunucusu tek temaya bağlı; `Vite::useBuildDirectory()` istek başına ayarlanmalı; CI karmaşık |

**Öneri: A.** "Ayrı çıktı klasörü" hedefi, Rolldown çıktı adlandırmasıyla (`public/build/themes/{slug}/…`) tek manifest içinde sağlanır. Site sayısı/tema sayısı büyürse B'ye geçiş `vite.themes.js` yardımcısı sayesinde küçük bir değişiklik olur. → **Karar kaydı K-0xx.**

### 3.2 `vite.config.js` taslağı

```js
// vite.themes.js — themes/*/theme.json'u okuyup girişleri üretir (yalnızca Node fs, ek paket yok)
import fs from 'node:fs';
import path from 'node:path';

export function themeInputs(root = 'themes') {
  return fs.readdirSync(root, { withFileTypes: true })
    .filter((d) => d.isDirectory() && fs.existsSync(path.join(root, d.name, 'theme.json')))
    .flatMap((d) => {
      const manifest = JSON.parse(fs.readFileSync(path.join(root, d.name, 'theme.json'), 'utf8'));
      return Object.values(manifest.assets ?? {}).map((rel) => path.posix.join(root, d.name, rel));
    })
    .filter((file) => fs.existsSync(file));
}

export function themeOf(id) {
  const m = id.replaceAll('\\', '/').match(/\/themes\/([a-z0-9-]+)\//);
  return m ? m[1] : 'core';
}
```

```js
// vite.config.js (hedef hali)
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { themeInputs, themeOf } from './vite.themes.js';

export default defineConfig({
  plugins: [
    laravel({
      input: ['resources/css/app.css', 'resources/js/app.js', ...themeInputs()],
      refresh: ['themes/**/views/**', 'sites/*/views/**', 'app/Livewire/**', 'resources/views/**'],
    }),
    tailwindcss(),
  ],
  build: {
    // Vite 8 (Rolldown): rolldownOptions; rollupOptions geriye uyumluluk takma adı
    rolldownOptions: {
      output: {
        entryFileNames: (chunk) => `themes/${themeOf(chunk.facadeModuleId ?? '')}/[name]-[hash].js`,
        assetFileNames: (asset) => `themes/${themeOf(asset.originalFileNames?.[0] ?? '')}/[name]-[hash][extname]`,
      },
    },
  },
  server: { watch: { ignored: ['**/storage/framework/views/**'] } },
});
```

Notlar:

- Mevcut `bunny('Instrument Sans')` font tanımı ve `fonts` seçeneği: laravel-vite-plugin 3'ün font özelliğinin **self-host edip etmediği** Adım 1'de doğrulanacak. Self-host ediyorsa temaların `fonts` listesi buradan üretilir; etmiyorsa `@fontsource-variable/*` npm paketleri tema CSS'inde `@import` edilir (KVKK: üçüncü taraf font CDN'ine kullanıcı IP'si gitmesin; performans: aynı origin + preload).
- Paylaşılan çekirdek JS (Alpine eklentileri, `focus-trap` vb.) `resources/js/storefront.js` içinde; temalar `import` eder, Rolldown ortak chunk çıkarır.
- Yeni tema eklendiğinde `vite.config.js` değişmez; `npm run build` yeterli.

### 3.3 Blade'de kullanım

```blade
{{-- themes/sade/views/layouts/app.blade.php --}}
<head>
  …
  @themeAssets          {{-- = @vite(ThemeManager::assetEntries()) --}}
  @themeTokens          {{-- <style nonce>:root{…}</style> --}}
  @livewireStyles
</head>
```

- `ThemeManager::assetEntries()`: aktif temanın `assets.css/js`; tema kendi asset'ini tanımlamamışsa **zincirde ilk tanımlayan parent'ınki** kullanılır (CSS'siz "yalnızca view override eden" mini temalar mümkün).
- `@themeFontPreload`: aktif tema fontlarından yalnızca **ilk ekranda kullanılan 1–2 dosya** için `<link rel="preload" as="font" type="font/woff2" crossorigin>` basar (`Vite::asset()` ile hash'li URL).
- Testlerde `withoutVite()` kullanılır; tarayıcı testlerinden önce `npm run build`.

---

## 4. Bölüm (section) tabanlı ana sayfa

### 4.1 Veri modeli

Bölümler tek bir **düzen belgesi (layout document)** olarak saklanır — Filament `Builder` alanının JSON çıktısıyla birebir uyumlu, sıralama ve taslak/yayın basit.

```
theme_layouts
  id               bigint PK
  page             varchar(64)     -- 'home' (ileride 'category-top', 'landing:{slug}')
  theme            varchar(32)     -- slug; tema değişince her temanın düzeni ayrı korunur
  status           enum('draft','published')
  sections         json            -- [{ id: uuid, type: 'hero', enabled: true, settings: {...}, blocks: [...] }, ...]
  locale           varchar(8) null -- null = tüm diller; çeviri alanları settings içinde {tr:…, en:…}
  revision         int unsigned
  published_at     timestamp null
  updated_by       FK users null
  timestamps
  UNIQUE(page, theme, status, locale)
```

- Her (page, theme) için en fazla **bir taslak + bir yayın**. "Yayınla" = taslağın `sections`'ını yayına kopyala, `revision++`, `activity()` kaydı; eski yayın `theme_layout_versions` tablosunda son 20 sürüm olarak saklanır (geri alma).
- Yayın kaydı yoksa `theme.json → default_layout.home` kullanılır (yeni kurulum boş görünmez).
- Zamanlama: bölüm seviyesinde isteğe bağlı `settings.visible_from / visible_until` (kampanya bannerı); render sırasında filtrelenir, önbellek TTL'i en yakın sınıra göre ayarlanır.
- Model: `App\Domain\Content\Models\ThemeLayout`; Action'lar: `SaveLayoutDraftAction`, `PublishLayoutAction`, `RevertLayoutAction`, `ResetLayoutToDefaultAction`.

### 4.2 Bölüm tipleri ve ayar şemaları

Bölüm tipi **çekirdekte PHP sınıfı** olarak tanımlanır (veri sözleşmesi temadan bağımsız olmalı); tema yalnızca görünümü ve isteğe bağlı **ek sunum ayarlarını** sağlar.

```php
interface SectionType
{
    public static function key(): string;                 // 'featured-products'
    public function label(): string;                      // 'Öne çıkan ürünler'
    /** @return array<string, SettingDefinition> */
    public function schema(): array;                      // çekirdek ayarlar (aynı SettingDefinition tipleri)
    public function resolve(SectionInstance $s): SectionData; // tema-bağımsız DTO üretir (sorgu burada)
    public function cacheTtl(): ?int;                     // null = layout revision'a bağlı süresiz
}
```

Tema ek ayarları: `themes/{slug}/views/sections/{type}.json` (isteğe bağlı), aynı `fields` formatı; çekirdek şemayla birleştirilir (örn. Zarif'in hero'su için `ornament: toggle`).

| Tip | Çekirdek ayarlar (özet) | Üretilen DTO |
|---|---|---|
| `hero` | `image` (media), `mobile_image`, `heading`, `subheading` (translatable), `cta_label`, `cta_link` (link tipi: ürün/kategori/sayfa/URL), `height: small/medium/large`, `text_align`, `overlay_opacity: range 0–80` | `HeroData` |
| `slider` | `slides: repeater(max 5)` [image, mobile_image, heading, link], `autoplay: toggle (varsayılan kapalı — a11y)`, `interval` | `SliderData` |
| `category-showcase` | `categories: category_picker (çoklu, sıralı)`, `columns: 2/3/4`, `show_count` | `CategoryShowcaseData` |
| `featured-products` | `source: manual/category/bestsellers/new/on_sale`, `products: product_picker` (manual ise), `category` (category ise), `limit: 4–24`, `heading`, `layout: grid/carousel` | `ProductListData` |
| `banner` | `image`, `mobile_image`, `link`, `heading`, `text`, `width: contained/full` | `BannerData` |
| `rich-text` | `content: richtext (sanitize edilmiş HTML)`, `width: narrow/wide`, `align` | `RichTextData` |
| `newsletter` | `heading`, `text`, `consent_text` (KVKK açık rıza metni bağlantısı) | `NewsletterData` (form Livewire) |

Alan tipleri ve Filament karşılıkları (tek eşleme tablosu — tema ayarları ve bölüm ayarları **aynı** `SettingDefinition` sistemini kullanır):

| `type` | Filament bileşeni | Doğrulama |
|---|---|---|
| `color` | `ColorPicker` | hex regex |
| `font` | `Select` (fonts allowlist) | allowlist |
| `select` | `Select` / `ToggleButtons` (≤4 seçenek) | `in:` |
| `toggle` | `Toggle` | bool |
| `range` / `number` | `TextInput::numeric()` + min/max | `between` |
| `text` / `textarea` | `TextInput` / `Textarea` (translatable ise dil sekmeleri) | `max` |
| `richtext` | `RichEditor` (sınırlı araç çubuğu) | HTML Purifier ile sanitize (kaydederken) |
| `image` | `SpatieMediaLibraryFileUpload` (koleksiyon: `theme-sections`) | mime: jpeg/png/webp/avif, max 5 MB |
| `link` | `Select` (tür) + bağlı `Select`/`TextInput` | URL: yalnızca `https`/göreli |
| `product_picker` / `category_picker` | `Select::searchable()->multiple()` | var olan ID |
| `repeater` | `Repeater` | `max_items` |

### 4.3 Render akışı

```
HomeController@__invoke
  → ThemeLayoutRepository::published('home', theme, locale)   (önizlemede: draft)
  → foreach section (enabled, görünür zaman aralığında, tema destekliyor):
        SectionRegistry::get(type)->resolve($section)  → SectionData (DTO)
        Cache::remember("section:{layoutRevision}:{sectionId}:{locale}", ttl)
  → view('theme::pages.home', ['sections' => list<RenderedSection>])

themes/*/views/pages/home.blade.php
  @foreach ($sections as $section)
     <x-theme::section :section="$section" />   {{-- sarmalayıcı: id, aria-labelledby, boşluk --}}
        → @include("theme::sections.{$section->type}", ['data' => $section->data, 'settings' => $section->settings])
  @endforeach
```

- Bir bölümün `resolve()`'u istisna fırlatırsa: üretimde bölüm atlanır + `report()`; yerelde hata gösterilir. Tek bölüm sayfayı çökertmez.
- N+1 önlemi: `featured-products` vb. `resolve()` içinde eager-load; tüm bölümler için ürün ID'leri toplanıp tek sorguda alınması (`SectionRegistry::prefetch()`) ikinci iterasyonda değerlendirilir.
- İlk bölüm (genellikle hero) **LCP adayıdır**: renderer ilk görsel bölümüne `priority: true` bayrağı geçer → `fetchpriority="high"`, `loading="eager"`; diğerleri `loading="lazy"`.
- Tam sayfa önbelleği bu fazda yok (Faz 15); bölüm verisi önbelleği yeterli.

### 4.4 Admin düzenleme (Filament)

Filament ekranları (`app/Filament/Pages/Appearance/*`, "Görünüm" navigasyon grubu, `manage_appearance` izni — spatie/permission):

1. **Temalar** (`ThemesPage`): kart ızgarası (screenshot, ad, sürüm, parent, "Aktif" rozeti), "Önizle" ve "Etkinleştir" aksiyonları. Etkinleştirme onay modalı; `ActivateThemeAction`.
2. **Tema ayarları** (`ThemeSettingsPage`): manifest zincirinden **dinamik form** (`SettingDefinition → Filament Field` eşlemesi), grup başına `Section`; "Varsayılana dön" aksiyonu; sağda canlı önizleme paneli.
3. **Ana sayfa düzenleyici** (`HomeLayoutPage`):
   - Filament `Builder` alanı; her bölüm tipi bir `Builder\Block` (schema'dan dinamik üretilir), `reorderable()` (sürükle-bırak), `collapsible()`, `cloneable()`, blok başlığında önizleme etiketi (`label(fn ($state) => …)`).
   - Bloklar yalnızca aktif temanın `sections.home` listesinden sunulur.
   - Butonlar: **Taslağı kaydet** · **Önizle** (yeni sekme) · **Yayınla** · **Sürüm geçmişi** (geri al) · **Varsayılan düzene sıfırla**.
   - Taslak otomatik kaydedilir (debounce 2 sn, `wire:model.live.debounce`), yayın açık aksiyondur.

### 4.5 Canlı önizleme

- Önizleme rotası: `GET /__preview/{token}` → token'a bağlı `PreviewContext` (tema slug'ı, layout `draft`, kaydedilmemiş tema ayarları) **Redis'te 30 dk** (`Cache::put("preview:{token}", …)`) tutulur; token = 40 karakter rastgele, kullanıcı ID'sine bağlı.
- `PreviewMiddleware`: yalnızca oturum açmış ve `manage_appearance` iznine sahip kullanıcı; token sahibi ile oturum kullanıcısı aynı olmalı. Yanıtlara `X-Robots-Tag: noindex`, `Cache-Control: no-store`, üstte sabit "Önizleme modu — yayında değil" şeridi.
- Filament sayfası sağ panelde `<iframe src="/__preview/{token}?path=/">` gösterir; form değiştikçe Livewire `PreviewContext`'i günceller ve iframe'e `postMessage('theme-preview:refresh')` gönderir:
  - **Yalnızca token değişikliği** (renk/font/radius): iframe içindeki küçük betik `:root` değişkenlerini **yeniden yüklemeden** günceller (anında geri bildirim).
  - **Yapısal değişiklik** (bölüm ekle/sırala, view seçenekleri): iframe yeniden yüklenir; kaydırma konumu korunur.
- Cihaz genişliği düğmeleri: 375 / 768 / 1280 px (iframe genişliği).
- Önizleme, CSP `frame-ancestors 'self'` ile yalnızca aynı origin'de çerçevelenebilir; üretim rotaları `frame-ancestors 'none'`.
- Önizlemedeki sepet/checkout etkileşimleri devre dışı (Livewire aksiyonları önizleme bağlamında `abort(403)`), sipariş oluşamaz.

---

## 5. Varsayılan tema: "Sade"

**Tasarım ilkesi:** nötr, hızlı, mobil öncelikli; her mağazaya uyacak kadar karaktersiz, ama özenli. Tek yazı tipi (Instrument Sans — mevcut), nötr gri skala + tek ana renk, `radius: md`, gölge yerine ince kenarlık.

### 5.1 Klasör yapısı

```
themes/sade/
  theme.json
  screenshot.webp
  lang/tr.json, lang/en.json
  assets/css/theme.css, assets/css/components.css
  assets/js/theme.js                 # Alpine bileşen kayıtları (menu, gallery, drawer)
  views/
    layouts/app.blade.php, layouts/checkout.blade.php (sade başlık, dikkat dağıtmayan), layouts/account.blade.php
    partials/header.blade.php, footer.blade.php, announcement-bar.blade.php, pagination.blade.php, breadcrumbs.blade.php, skip-link.blade.php
    components/…                     # anonim Blade bileşenleri (<x-theme::…>)
    livewire/…                       # Livewire görünümleri
    sections/…                       # ana sayfa bölümleri
    pages/home, category/show, product/show, search/index, cart/index, checkout/*, account/*, page/show, blog/index, blog/show
    errors/404, 419, 429, 500, 503
```

### 5.2 Sayfa ve bileşen envanteri

| Alan | Bileşen | Tür | Notlar |
|---|---|---|---|
| **Header** | `partials.header` | Blade + Alpine | Duyuru şeridi, logo (`GeneralSettings`), ana menü, arama tetikleyici, hesap, sepet sayacı. `header_style` ve `sticky_header` ayarlarına uyar. Yapışkan başlık `position: sticky` (JS'siz), yükseklik sabit → CLS yok |
| **Mega menü** | `components.mega-menu` | Blade + Alpine | `MenuData` ağacı (3 seviye). Masaüstünde hover-intent (150 ms) **ve** tıklama ile açılır; `button[aria-expanded]` + `aria-controls`; Esc kapatır, odak tetikleyiciye döner; ok tuşlarıyla gezinme; isteğe bağlı kategori görseli kolonu. "Disclosure" deseni (ARIA `menu` rolü değil) |
| **Mobil menü** | `components.mobile-menu` | Blade + Alpine | `<dialog>` tabanlı çekmece; odak tuzağı (`x-trap` — Alpine Focus eklentisi), kaydırma kilidi, akordeon alt seviyeler, ≥44×44 px dokunma hedefleri |
| **Arama** | `App\Livewire\Storefront\SearchAutocomplete` | **Livewire** | Debounce 250 ms, min 2 karakter, ürün + kategori önerileri, `role="combobox"` + `aria-activedescendant` + `listbox`; JS yoksa `<form action="/arama">` çalışır. Sonuç sayfası `search/index` (kategori şablonunu yeniden kullanır) |
| **Ürün kartı** | `components.product-card` | Blade | Girdi: `ProductCardData`. `<picture>` + `srcset`, oran kutusu (`aspect-ratio`), ikinci görsel hover (yalnızca `hover: hover` cihazlar), rozetler, fiyat (`components.price`: indirim, son 30 gün en düşük fiyat), puan, hızlı sepete ekle (varyantsız ürünlerde Livewire `AddToCartButton`). Kartın tamamı tıklanabilir ama tek link (başlık linki + `::after` örtüsü) |
| **Kategori + filtre** | `category/show` + `App\Livewire\Storefront\ProductListing` | **Livewire** | Filtreler (özellik, fiyat aralığı, stok, marka), sıralama, sayfalama (varsayılan; SEO dostu `?page=`) veya "daha fazla yükle". Durum URL'e yazılır (`#[Url]`) → paylaşılabilir/geri tuşu çalışır. Mobilde filtreler çekmecede, "X sonuç göster" butonu. Sonuç sayısı `aria-live="polite"`. İlk render sunucuda (SEO) |
| **Ürün detay galerisi** | `components.product-gallery` | Blade + Alpine | Ana görsel + küçük resimler, kaydırma (scroll-snap, JS'siz çalışır), tıklayınca tam ekran lightbox (`<dialog>`), masaüstünde hover-zoom (yüksek çözünürlüklü görsel yalnızca etkileşimde yüklenir), video desteği. Varyant değişince görsel seti değişir (Livewire olayı `variant-selected` → Alpine) |
| **Ürün detay** | `product/show` + `App\Livewire\Storefront\VariantPicker`, `AddToCartForm` | Blade + **Livewire** | Varyant seçimi (renk swatch'ları `radiogroup`), stok durumu, adet, sepete ekle, akordeon açıklama/özellikler/kargo-iade, ilgili ürünler, yorumlar, JSON-LD (`Product`, `BreadcrumbList`) |
| **Sepet çekmecesi** | `App\Livewire\Storefront\CartDrawer` | **Livewire** | `cart-updated` olayıyla açılır; satır adet değiştir/sil, ara toplam, ücretsiz kargo eşiği ilerleme çubuğu, "Sepete git" / "Ödemeye geç". `<dialog>` + odak yönetimi; ekleme sonrası `aria-live` duyurusu. İş mantığı Faz 6 `Cart` Action'larında |
| **Sepet sayfası** | `cart/index` | Blade + Livewire (`CartLines`) | JS'siz form fallback'i ile |
| **Checkout** | `layouts/checkout` + `checkout/*` kabukları | Blade (+ Faz 6 Livewire adımları) | Bu fazda: düzen, adım göstergesi (`aria-current="step"`), form alanı bileşenleri, sipariş özeti kartı. Adım mantığı Faz 6 |
| **Hesabım** | `layouts/account` + `account/*` kabukları | Blade (+ Faz 9) | Giriş/kayıt/şifre sıfırlama (Fortify görünümleri temadan), panel, siparişler, adresler, favoriler — iskelet |
| **İçerik** | `page/show`, `blog/index`, `blog/show` | Blade | Faz 11 modelleriyle dolacak; şablon ve DTO sözleşmesi şimdi |
| **404** | `errors/404` | Blade | Arama kutusu + popüler kategoriler (önbellekli), ana sayfa linki |
| **500 / 503** | `errors/500`, `errors/503` | **Saf Blade** | DB/Redis/ayar/Vite'a **bağımlı değil** (çöken servis yüzünden hata sayfası da çökmesin): satır içi minimal CSS, sabit metin, mağaza adı `config('app.name')` |
| **419 / 429** | `errors/419`, `errors/429` | Blade | "Sayfayı yenileyin" / "Biraz bekleyin" |

**Ortak Blade bileşenleri (`components/`):** `button`, `link`, `icon` (SVG sprite, `aria-hidden`), `image` (srcset/picture), `price`, `badge`, `rating`, `breadcrumbs`, `input`, `select`, `checkbox`, `radio-group`, `quantity-input`, `accordion`, `tabs`, `drawer`, `modal`, `toast` (Livewire olaylarını dinleyen, `role="status"`), `skeleton`, `section` (bölüm sarmalayıcı), `container`, `heading`.

### 5.3 Blade component / Livewire ayrımı

**Kural:** Sunucu durumu değiştiren veya sunucudan veri isteyen etkileşim → **Livewire**; yalnızca istemci tarafı görünüm durumu (aç/kapa, sekme, galeri) → **Blade + Alpine**; statik → **Blade**.

| Livewire (sınıf `app/Livewire/Storefront`, görünüm `theme::livewire.*`) | Blade + Alpine | Saf Blade |
|---|---|---|
| `SearchAutocomplete`, `ProductListing` (filtre/sıralama/sayfalama), `VariantPicker`, `AddToCartForm`, `AddToCartButton`, `CartDrawer`, `CartCounter`, `CartLines`, `NewsletterForm`, `WishlistToggle`, `ReviewForm`; Faz 6/9: checkout adımları, adres formları | header, mega menü, mobil menü, galeri/lightbox, akordeon, sekmeler, modal/çekmece kabuğu, toast | ürün kartı, fiyat, rozet, breadcrumb, footer, bölümler (newsletter hariç), sayfalama |

- Livewire sınıfları **temada değil** çekirdekte: temalar yalnızca görünümünü değiştirir. Görünümde kullanılan public özellikler/aksiyonlar sınıfın docblock'unda **görünüm sözleşmesi** olarak belgelenir (tema yazarı için).
- Livewire bileşenleri doğrudan Eloquent modelini public özellik olarak açmaz; ID tutar, render'da DTO üretir (hem sözleşme hem güvenlik: model özellikleri istemciye sızmaz).
- Livewire 4 tek dosyalı (SFC/"view-based") bileşenler mağaza önyüzünde **kullanılmaz** — mantığı temaya taşır, kuralı deler.
- Ağır Livewire bileşenleri (`CartDrawer`, `ReviewForm`) `lazy` yüklenir; `ProductListing` ilk render'ı sunucuda.

### 5.4 Tema-bağımsız view-model / veri sözleşmesi

Konum: `app/View/Data/*` (readonly sınıflar, ek paket yok; `spatie/laravel-data` gerekirse açık soru). Temalar **yalnızca bunları** görür; Eloquent modeli, query builder, `DB`, servis container çağrısı temalarda yasak.

```php
final readonly class ProductCardData
{
    public function __construct(
        public int $id,
        public string $name,
        public string $url,
        public ImageData $image,
        public ?ImageData $hoverImage,
        public PriceData $price,
        /** @var list<BadgeData> */ public array $badges,
        public ?float $rating,
        public int $reviewCount,
        public bool $inStock,
        public bool $hasVariants,   // true → hızlı ekle yerine "Seçenekleri gör"
    ) {}
}

final readonly class PriceData
{
    public function __construct(
        public string $formatted,          // "1.299,90 ₺" — biçimlendirme çekirdekte (Money)
        public ?string $compareAtFormatted,
        public ?int $discountPercent,
        public ?string $lowest30DaysFormatted, // CommerceSettings::show_lowest_price_30_days
        public bool $includesVat,
    ) {}
}

final readonly class ImageData
{
    public function __construct(
        public string $src,                  // varsayılan boyut
        public string $srcset,               // "…-320.webp 320w, …-640.webp 640w, …"
        public ?string $avifSrcset,
        public string $alt,                  // boşsa ürün adı; dekoratifse ''
        public int $width,
        public int $height,                  // oran için zorunlu (CLS)
        public ?string $placeholder,         // LQIP/blurhash data URI (isteğe bağlı)
    ) {}
}
```

Diğer sözleşmeler: `ProductDetailData` (varyant matrisi, galeri `list<MediaData>`, özellikler, breadcrumbs, SEO), `CategoryPageData` (kategori, filtre tanımları `list<FilterData>`, aktif filtreler, sıralama seçenekleri, sayfalı ürünler `LengthAwarePaginator<ProductCardData>`), `MenuData`/`MenuItemData` (ağaç), `CartData`/`CartLineData` (Faz 6), `BreadcrumbData`, `SeoData`, `StoreData` (ad, logo, iletişim, sosyal — `Store` sınıfından), `SectionData` alt tipleri.

- Üretim: `App\View\Presenters\ProductCardPresenter::fromModel(Product $p): ProductCardData` (Faz 4 modelleriyle); Faz 4 bitmeden `Database\Fakes\FakeCatalog` aynı DTO'ları üretir → tema geliştirme bloklanmaz.
- Paylaşılan global veri (`StoreData`, `MenuData`, sepet sayacı) `View::composer('theme::layouts.*', …)` ile, istek başına bir kez ve önbellekli.
- Sözleşme değişikliği = **tema API değişikliği**: `theme.json → requires.core` sürüm aralığıyla korunur; DTO'ya alan ekleme minor, alan kaldırma/yeniden adlandırma major.

---

## 6. İkinci tema: "Zarif" (tesbih için klasik/lüks)

### 6.1 Tasarım yönü

**Fikir:** "Usta işi bir el yapımı nesneyi müzede sergiler gibi." Sakin, ağır, cömert boşluklu; ürün fotoğrafı kahraman, arayüz geri planda. Tesbihin malzemeleri (kehribar, oltu taşı, ceviz/abanoz, gümüş püskül) paletin kaynağı.

### 6.2 Renk paleti (kontrastlar `#FBF8F3` fildişi zemine göre hesaplandı)

| Belirteç | Renk | Ad | Kullanım | Kontrast |
|---|---|---|---|---|
| `--color-background` | `#FBF8F3` | Fildişi | Sayfa zemini | — |
| `--color-surface` | `#F2EADC` | Keten | Kart, footer, filtre paneli | — |
| `--color-foreground` | `#1E1A16` | Mürekkep | Gövde metni | 16.3:1 ✅ |
| `--color-muted` | `#5E544A` | Kül | İkincil metin | 7.0:1 ✅ (keten üstünde 6.2:1) |
| `--color-primary` | `#5B3A22` | Ceviz | Buton, link, aktif durum | 9.6:1 ✅ (üstünde fildişi yazı 9.6:1) |
| `--color-accent` | `#7D5F1E` | Eski altın (metin güvenli) | Fiyat indirimi, vurgu metni | 5.6:1 ✅ |
| `--color-ornament` | `#B08D3C` | Altın varak | **Yalnızca dekoratif**: ince çizgiler, ayraçlar, ikon süsleri | 2.9:1 ❌ metin için yasak |
| `--color-danger` | `#6B1E2A` | Bordo | Hata, "son ürünler" | 10.8:1 ✅ |
| Koyu bölüm | `#16130F` | Oltu | Hero/banner koyu varyantı; üstünde fildişi 17.5:1, açık altın `#C9A54E` 7.9:1 | ✅ |

> `--color-ornament` sözlüğe Zarif'e özel eklenir; `theme:validate` ve Blade lint, bu rengin `text-*` sınıfıyla kullanılmasını uyarır.

### 6.3 Tipografi

- **Başlık:** *Cormorant Garamond* (500/600 + italik) — klasik, yüksek kontrastlı serif; Türkçe karakterleri (ğ, ş, ı, İ) tam destekler. Büyük boyutlarda (≥ 28 px) kullanılır; küçük boyutta ince kalır, bu yüzden H4 altı başlıklar gövde fontuyla.
- **Gövde/arayüz:** *Inter* (variable, 400–600) — okunaklı, fiyat ve form rakamları için `font-variant-numeric: tabular-nums`.
- **Etiketler:** Inter 500, `uppercase`, `letter-spacing: 0.12em`, 12–13 px (ör. "YENİ", kategori üst başlığı). Türkçe büyük harf için `lang="tr"` zorunlu (`i → İ`).
- Ölçek: 1.250 (major third); `--text-base-size` 16 px (ayardan 15–18).
- Alternatif (açık soru): başlıkta *Playfair Display* (daha kalın, küçük boyutta daha dayanıklı) veya *EB Garamond*.

### 6.4 Görsel dil

- **Başlık:** ortalanmış logo (`header_style: centered`), altında ince (1 px, `--color-ornament`) çizgi; menü öğeleri harf aralıklı küçük büyük harf.
- **Boşluk:** Sade'ye göre ~1.5× dikey boşluk; ürün ızgarası masaüstünde 3 sütun (daha büyük görsel), mobilde 2.
- **Köşe:** `radius: sm` (2 px) — keskin, ciddi; butonlar dikdörtgen, ana buton ceviz dolgulu, ikincil buton ince kenarlık.
- **Gölge yok;** derinlik keten zemin katmanlarıyla.
- **Süsleme:** tezhip/geometrik motiften türetilmiş **tek** SVG ayraç (bölüm başlıklarının altında, `aria-hidden`); aşırıya kaçmamak için yalnızca bölüm başlığında ve footer'da.
- **Fotoğraf yönergesi (mağaza için):** sıcak ışık, keten/ceviz zemin, makro boncuk detayı; ürün listesinde tutarlı 4:5 oran; ikinci görsel elde/kullanımda çekim.
- **Hareket:** yavaş ve az — 250 ms opaklık/translate geçişleri, hover'da görsel 1.03 ölçek; `prefers-reduced-motion` ile kapalı.
- **Ürün kartı:** ad serif, fiyat sans; rozetler metin tabanlı ("Sınırlı sayıda" — dekoratif çerçeveli).
- **Override edilecek dosyalar (sistemi kanıtlamak için bilinçli olarak az):** `layouts/app` (yalnızca header/footer partial seçimi), `partials/header`, `partials/footer`, `components/product-card`, `components/section-heading`, `sections/hero`, `pages/home`; `lang/tr.json` (2–3 metin farkı: "Koleksiyonu keşfedin"). Geri kalan her şey (kategori, ürün detay, sepet, checkout, hesabım, hatalar) **Sade'den fallback** ile gelir.

---

## 7. Erişilebilirlik ve performans kuralları

### 7.1 Erişilebilirlik (WCAG 2.2 AA) — her tema için zorunlu

| Kural | Uygulama |
|---|---|
| Kontrast (1.4.3, 1.4.11) | Metin ≥ 4.5:1, büyük metin/arayüz bileşeni ≥ 3:1. Varsayılan paletler doğrulanmış; admin renk seçiminde uyarı (§2.8) |
| Klavye (2.1.1, 2.1.2) | Tüm etkileşimler klavyeyle; odak tuzağı yalnızca açık modal/çekmecede; Esc kapatır |
| Görünür odak (2.4.7, **2.4.11 Odak gizlenmez**) | `:focus-visible` 2 px `--color-focus`; yapışkan header odaklanan öğeyi örtmez (`scroll-padding-top: var(--header-height)`) |
| Atlama linki (2.4.1) | `partials/skip-link` → `#main` |
| Landmark ve başlıklar (1.3.1) | `header/nav[aria-label]/main/footer`; sayfa başına tek `h1`; bölümler `aria-labelledby` |
| **Dokunma hedefi (2.5.8)** | Min 24×24 CSS px (hedef 44×44 mobil) |
| **Sürükleme alternatifi (2.5.7)** | Fiyat aralığı kaydırıcısının yanında sayı girişleri; galeri kaydırması için ok butonları |
| **Tutarlı yardım (3.2.6)** | İletişim/WhatsApp linki her sayfada aynı yerde (footer) |
| **Gereksiz tekrar girişi (3.3.7)** | Checkout kabuğunda "fatura adresi teslimatla aynı" varsayılan |
| **Erişilebilir kimlik doğrulama (3.3.8)** | Giriş formunda yapıştırma/parola yöneticisi engellenmez, `autocomplete` öznitelikleri |
| Hareket | Otomatik slider varsayılan kapalı; açıksa duraklat butonu (2.2.2); `prefers-reduced-motion` |
| Formlar (3.3.1, 3.3.2, 4.1.3) | Her alanda görünür `<label>`, hata metni `aria-describedby` + `aria-invalid`; Livewire doğrulama hataları `aria-live` |
| Görseller (1.1.1) | Ürün görsellerinde alt metin (boşsa ürün adı + varyant), dekoratif görsel `alt=""`; ikonlar `aria-hidden` + görünmez etiket |
| Dil (3.1.1, 3.1.2) | `<html lang="{{ app()->getLocale() }}">`; Türkçe büyük harf dönüşümü için doğru `lang` |
| Yeniden akış (1.4.10) | 320 px'te yatay kaydırma yok; %200 yakınlaştırmada içerik kaybı yok |

Araçlar: tarayıcı testlerinde **axe-core** taraması (0 ihlal: serious/critical), manuel klavye ve VoiceOver kontrol listesi (§9.3).

### 7.2 Performans (Core Web Vitals — mobil, p75 hedefleri)

| Metrik | Hedef | Önlemler |
|---|---|---|
| **LCP** | ≤ 2.5 sn | LCP görseli (hero/ürün ana görseli) `fetchpriority="high"`, `loading="eager"`, `decoding="async"`, preload yok (fetchpriority yeterli); sunucu yanıtı (TTFB) ≤ 600 ms — bölüm verisi önbellekli; kritik font preload |
| **CLS** | ≤ 0.1 | Tüm görsellerde `width/height` veya `aspect-ratio`; yapışkan header sabit yükseklik; font `size-adjust`'lı fallback (`@font-face` override metrikleri); Livewire lazy bileşenleri için sabit boyutlu iskelet |
| **INP** | ≤ 200 ms | Alpine ile hafif etkileşimler; Livewire istekleri `wire:loading` ile anında geri bildirim; arama debounce; uzun listelerde sanal kaydırma yok, sayfalama var |

**Görseller:**

- medialibrary dönüşümleri (Faz 2): genişlikler **320, 480, 640, 960, 1280, 1600, 2048**; WebP + AVIF; `<picture>` içinde AVIF → WebP → JPEG sırası (`components.image`).
- `sizes` zorunlu ve bileşene özgü: ürün kartı `(min-width: 1280px) 25vw, (min-width: 768px) 33vw, 50vw` (ızgara sütun ayarından hesaplanır); hero `100vw`.
- Ekran dışındaki görseller `loading="lazy"`; LQIP (küçük bulanık data-URI) isteğe bağlı.
- Görsel kalitesi: WebP q≈75, AVIF q≈50 (Faz 2 dönüşüm ayarlarıyla uyumlu).

**Fontlar:**

- Self-host, yalnızca **woff2**, **variable** tercih; Latin + Latin Extended (Türkçe) alt kümesi (`unicode-range`).
- `font-display: swap`; en fazla 2 aile, ilk ekranda en fazla 2 dosya preload.
- Fallback metrik eşleme (`size-adjust`, `ascent-override`) ile değişim kayması minimum.

**JS/CSS bütçesi (gzip, tema başına, ilk yük):** CSS ≤ 30 KB, JS (Livewire+Alpine dahil) ≤ 70 KB. `npm run build` sonrası bir betik (`scripts/check-bundle-size.mjs`) bütçe aşımında CI'ı kırar (Faz 16'ya bağlanır).

**Diğer:** `<link rel="preconnect">` yalnızca CDN/medya diski farklı origin'deyse; üçüncü taraf betik yok; Livewire `navigate` (SPA modu) **bu fazda kapalı** (önbellek/analitik etkileri ölçülmeden açılmaz — açık soru).

---

## 8. Uygulama adımları (sıralı)

> Her adım sonunda `composer check` (Pint, Larastan, Pest) temiz olmalı. Tamamlanan adımlar PLAN.md'de işaretlenir, CHANGELOG.md'ye tarihli not düşülür.

### Aşama A — Altyapı

- [ ] **A1. Spike ve kararlar:** (a) birden çok `anonymousComponentPath` aynı `theme` önekiyle öncelik sırasını doğrula; istek içinde yeniden kayıt (önizleme/test) yöntemini belirle. (b) laravel-vite-plugin `fonts` özelliğinin self-host davranışını doğrula. (c) Vite 8 `rolldownOptions.output` adlandırma fonksiyonlarını dene. (d) JSON Schema kütüphanesini seç. → DECISIONS.md'ye K-0xx kayıtları (tema build stratejisi, şema kütüphanesi, font stratejisi, layout veri modeli).
- [ ] **A2.** `themes/theme.schema.json` + `ManifestValidator` (şema + anlamsal kurallar) + birim testleri.
- [ ] **A3.** `Theme` değer nesnesi, `ThemeRepository` (keşif, döngü kontrolü, `bootstrap/cache/themes.php`), `theme:list`, `theme:validate`, `theme:cache`/`theme:clear` (`optimize`/`optimize:clear`'a bağlı).
- [ ] **A4.** `ThemeSettings` sınıfı + settings migration; `Store::theme()` → `ThemeManager`.
- [ ] **A5.** `ThemeManager`: aktif tema çözümleme sırası, `viewPaths()`, `activate()`; `ThemeServiceProvider` (view namespace, anonim bileşenler, errors, pagination, JSON çeviri); `bootstrap/providers.php` sırası; `SiteServiceProvider` docblock'u güncelle.
- [ ] **A6.** `TokenSanitizer` + `TokenCompiler` + `@themeTokens`, `@themeAssets`, `@themeFontPreload` direktifleri, `theme_setting()` yardımcısı; önbellek ve `revision` geçersiz kılma.
- [ ] **A7.** `resources/css/theme-core.css`, `vite.themes.js`, `vite.config.js` güncellemesi; boş Sade/Zarif iskeletiyle `npm run build` çıktısının `public/build/themes/{slug}/` altına düştüğünü doğrula.
- [ ] **A8.** `make:theme {slug} --parent=sade` komutu (manifest, CSS girişi `@source` satırları dahil, `lang/tr.json`, boş `views/`).

### Aşama B — Veri sözleşmesi ve Sade iskeleti

- [ ] **B1.** `app/View/Data/*` DTO'ları + Presenter arayüzleri; `FakeCatalog` (Faz 4 öncesi geliştirme ve testler için).
- [ ] **B2.** Sade `layouts/app`, `partials/*` (skip-link, header, footer), view composer'lar (`StoreData`, `MenuData`).
- [ ] **B3.** Ortak Blade bileşenleri (`button`, `icon`, `image`, `price`, `badge`, `input`, `drawer`, `modal`, `accordion`, `tabs`, `toast`…) + bileşen önizleme sayfası (`/__ui`, yalnızca local).
- [ ] **B4.** Mega menü + mobil menü (Alpine, Focus eklentisi), klavye davranışları.
- [ ] **B5.** Hata sayfaları (404/419/429/500/503); 500/503'ün bağımlılıksız render edildiğini test et.

### Aşama C — Bölümler ve ana sayfa

- [ ] **C1.** `SettingDefinition` + alan tipleri (tema ayarları ve bölümler ortak).
- [ ] **C2.** `theme_layouts` + `theme_layout_versions` migration'ları, `ThemeLayout` modeli, layout Action'ları (kaydet/yayınla/geri al/sıfırla) + Policy.
- [ ] **C3.** `SectionType` arayüzü, `SectionRegistry`, 7 bölüm tipi (`resolve()` + şema), `SectionRenderer` (hata izolasyonu, LCP önceliği, önbellek).
- [ ] **C4.** Sade `sections/*` görünümleri + `pages/home`; `default_layout` ile boş kurulumda ana sayfa dolu.

### Aşama D — Mağaza sayfaları (Sade)

- [ ] **D1.** Ürün kartı + `ProductListing` Livewire (filtre, sıralama, sayfalama, URL senkronu) + kategori sayfası + arama sonuç sayfası.
- [ ] **D2.** `SearchAutocomplete` (combobox erişilebilirliği).
- [ ] **D3.** Ürün detay: galeri/lightbox/zoom, `VariantPicker`, `AddToCartForm`, JSON-LD.
- [ ] **D4.** `CartDrawer`, `CartCounter`, sepet sayfası kabuğu (Faz 6 Action'larına bağlanacak arayüzlerle; şimdilik `FakeCart`).
- [ ] **D5.** Checkout ve hesabım düzen/kabukları; Fortify kimlik görünümlerinin temadan çözülmesi.
- [ ] **D6.** Statik sayfa, blog liste/detay şablonları.

### Aşama E — Yönetim paneli (Faz 3 bitmiş olmalı)

- [ ] **E1.** `ThemesPage` (listele, önizle, etkinleştir) + `ActivateThemeAction` + `manage_appearance` izni.
- [ ] **E2.** `ThemeSettingsPage` (manifest'ten dinamik form, kontrast uyarısı, varsayılana dön) + `UpdateThemeSettingsAction`.
- [ ] **E3.** `HomeLayoutPage` (Builder, sürükle-bırak, otomatik taslak, yayınla, sürüm geçmişi).
- [ ] **E4.** Önizleme: `PreviewContext`, `PreviewMiddleware`, `/__preview/{token}`, iframe + `postMessage` ile token anlık güncelleme, cihaz genişliği düğmeleri, CSP `frame-ancestors`.

### Aşama F — Zarif ve kalite

- [ ] **F1.** `make:theme zarif --parent=sade`; manifest (palet, fontlar, ayarlar), CSS, fontların self-host edilmesi.
- [ ] **F2.** Zarif override'ları (§6.4 listesi) + SVG ayraç + `lang/tr.json`.
- [ ] **F3.** Erişilebilirlik denetimi (axe + manuel klavye/VoiceOver) — iki tema, ana sayfa/kategori/ürün/sepet çekmecesi/404.
- [ ] **F4.** Performans denetimi (Lighthouse mobil, iki tema, 3 sayfa tipi) + paket boyutu betiği.
- [ ] **F5.** Güvenlik incelemesi (CLAUDE.md gereği): token sanitizasyonu, önizleme yetkisi, rich-text sanitizasyonu, yükleme kısıtları, view yolu enjeksiyonu; bulgular `SECURITY.md`'ye.
- [ ] **F6.** Dokümantasyon: `THEMES.md` (gerçek yapıya göre güncelle + §10.1 rehberi), `ARCHITECTURE.md` (`app/View/Data`, `theme_layouts`), `DECISIONS.md`, `PLAN.md` işaretleri, `CHANGELOG.md`.

---

## 9. Test planı

### 9.1 Pest — birim/özellik testleri (`tests/Feature/Theme/*`, `tests/Unit/Theme/*`)

Test temaları gerçek temalara dokunmamak için `tests/Fixtures/themes/{base,child,grandchild,broken,cyclic-a,cyclic-b}` altında; `ThemeRepository` kök yolu testte bu klasöre yönlendirilir.

**Manifest ve keşif**
- Geçerli manifest `Theme` nesnesine dönüşür; `slug` ≠ klasör adı → hata.
- Şema ihlalleri (eksik `name`, geçersiz `type`, `select` default'u options dışında, hatalı `token` adı, bilinmeyen alan) anlamlı hata yolu ile reddedilir (dataset ile).
- Var olmayan parent ve döngüsel parent reddedilir.
- Üretim modunda bozuk tema listeden düşer + log yazılır; yerelde istisna.
- `theme:cache` dosyası üretir; önbellek varken dosya sistemi taranmaz.

**Tema çözümleme**
- Sıra: önizleme > `ThemeSettings::$active` > `config('store.theme')` > `sade`; her katman geçersizken bir sonrakine düşer (dataset).
- `Store::theme()` aktif slug'ı döndürür.

**Fallback (view/bileşen/çeviri)**
- `grandchild → child → base`: yalnızca base'de olan view base'den, child'da ezilen child'dan çözülür (`View::getFinder()->find('theme::x')` yolunu doğrula).
- `sites/{code}/views` her şeyi ezer; `STORE_CODE` klasörü yoksa zincire eklenmez.
- `<x-theme::card>` anonim bileşeni zincir önceliğiyle çözülür (`Blade::render` ile).
- `errors::404` temadan render edilir; 500 sayfası DB bağlantısı kapalıyken (`DB::shouldReceive` / bağlantıyı bozarak) render olur.
- JSON çeviri önceliği: site > aktif > parent > sade.
- `activate()` sonrası (aynı süreçte) yeni tema görünümleri çözülür.

**Ayar → CSS değişkeni**
- Varsayılanlar manifest zincirinden derin birleştirmeyle gelir; alt tema `null` ile alanı kaldırabilir.
- `ThemeSettings` değeri default'u ezer; `TokenCompiler` çıktısı beklenen `:root{…}` dizgesi (snapshot).
- Sanitizasyon dataset'i: `red; } body{display:none}`, `#fff</style><script>`, `url(javascript:…)`, allowlist dışı font, aralık dışı sayı → hepsi default'a düşer, çıktıda `<`, `}`, `;` sızıntısı yok.
- `--color-on-primary` otomatik seçimi (açık/koyu ana renk).
- Ayar güncellenince `revision` artar ve önbellek anahtarı değişir; sayfa HTML'inde yeni değer görünür.
- Kontrast hesaplayıcı: bilinen çiftler (`#5B3A22`/`#FBF8F3` ≈ 9.56).

**Bölümler**
- Yayın yoksa `default_layout` render edilir; taslak yayın değildir (misafir taslağı görmez).
- `enabled: false` ve zaman aralığı dışındaki bölüm render edilmez; tema desteklemiyorsa atlanır.
- `resolve()` istisnası üretimde sayfayı çökertmez (bölüm atlanır, `report` çağrılır).
- Yayınla → sürüm tablosuna yazılır; geri al önceki içeriği getirir; activity log kaydı.
- Rich-text `<script>`/`onerror` temizlenir; `link` alanında `javascript:` reddedilir.
- Policy: `manage_appearance` izni olmayan kullanıcı layout kaydedemez/yayınlayamaz.

**Önizleme**
- İzinsiz kullanıcı / başkasının token'ı / süresi dolmuş token → 403/404.
- Önizleme yanıtında `X-Robots-Tag: noindex` ve `Cache-Control: no-store`; önizlemede sepet aksiyonları 403.

**Sözleşme ve mimari korumaları**
- Pest `arch()`: `App\Support\Theme` ve `App\View\Data` `App\Filament`'e bağımlı değil; `App\View\Data` yalnızca skaler/DTO içerir.
- Blade tarama testi (`themes/**/*.blade.php`): `::query(`, `DB::`, `->save(`, `->delete(`, `app(`, `@php` içinde model kullanımı, `{!! !!}` (izinli liste dışı), sözlük dışı renk sınıfları (`bg-red-500` vb.) yasak.
- Her temanın `lang/tr.json` anahtarları Sade'nin alt kümesi / eksik anahtar raporu.
- Her tema için tüm ana sayfa tipleri `FakeCatalog` ile 200 döner (tema × rota dataset'i) — "duman testi".

**Livewire**
- `ProductListing`: filtre/sıralama URL'e yazılır, URL'den geri okunur; sonuç sayısı güncellenir.
- `SearchAutocomplete`: 2 karakter altı istek yok, sonuçlar DTO.
- `CartDrawer` `cart-updated` olayıyla açılır (Faz 6'da gerçek sepetle genişler).

### 9.2 Tarayıcı testleri

- Araç: **Pest 5 browser testing** (Playwright tabanlı `pestphp/pest-plugin-browser`) — Pest yığınında kalmak için; kurulum Adım A1'de doğrulanır (alternatif: Laravel Dusk). Testlerden önce `npm run build`.
- Senaryolar (her iki tema, mobil 375 px ve masaüstü 1280 px):
  - Ana sayfa yüklenir, konsol hatası yok, axe taraması 0 serious/critical ihlal.
  - Klavye: Tab ile skip-link → menü; mega menü Enter/Esc/ok tuşları; odak geri dönüşü.
  - Mobil menü: açılır, odak tuzağı çalışır, Esc kapatır, arka plan kaydırması kilitli.
  - Arama: yaz → öneri listesi → ok tuşu + Enter ile ürün sayfası.
  - Kategori: filtre seç → URL değişir → geri tuşu önceki durumu getirir.
  - Ürün detay: varyant seç → galeri ve fiyat değişir; lightbox klavyeyle kapanır.
  - Sepete ekle → çekmece açılır, `aria-live` duyurusu, odak çekmecede.
  - Admin (E aşaması): renk değiştir → önizleme iframe'inde `--color-primary` yeniden yüklemeden değişir; bölüm sırala → yayınla → ön yüzde yeni sıra.
  - 320 px genişlikte yatay kaydırma yok; %200 yakınlaştırmada menü kullanılabilir.
- Görsel regresyon (isteğe bağlı, açık soru): ana sayfa/ürün kartı ekran görüntüsü karşılaştırması.

### 9.3 Manuel kontrol listesi (faz sonu)

- VoiceOver (macOS Safari + iOS) ile ürün bulma → sepete ekleme akışı.
- Lighthouse mobil: Performans ≥ 90, Erişilebilirlik 100, SEO ≥ 95 (ana sayfa, kategori, ürün; iki tema).
- Admin'de iki tema arasında geçiş, ayarların tema başına korunduğu.

---

## 10. Yeni tema yazma rehberi (taslak), kabul kriterleri, açık sorular

### 10.1 Yeni tema yazma rehberi (THEMES.md'ye taşınacak taslak)

1. **Oluştur:** `php artisan make:theme gece --parent=sade` → `themes/gece/` altında `theme.json`, `assets/css/theme.css` (core import + zincir `@source` satırları), `lang/tr.json`, boş `views/`.
2. **Kimlik:** `theme.json`'da `name`, `description`, `version`; editörde `$schema` sayesinde otomatik tamamlama.
3. **Belirteçler önce:** Görünümün çoğunu yalnızca `@theme` bloğundaki belirteçlerle değiştir (renk, font, radius). Çoğu tema için view kopyalamak gerekmez.
4. **Ayar aç:** Yöneticinin değiştirmesini istediğin belirteçleri `settings` altına `token` ile ekle. Token üretmeyen sunum seçenekleri için `theme_setting('grup.alan')`.
5. **Fontlar:** `fonts` listesine ekle, woff2 dosyalarını self-host et; en fazla 2 aile.
6. **Override:** Yalnızca değiştirmek istediğin view'ı parent'tan **aynı göreli yola** kopyala (`views/components/product-card.blade.php`). Kopyaladığın dosyanın sözleşmesine (`ProductCardData` alanları, Livewire bileşeninin public özellikleri) bağlı kal.
7. **Yasaklar:** View'larda sorgu, model, `DB`, servis çağrısı yok; sözlük dışı sabit renk sınıfı yok; `{!! !!}` yalnızca çekirdeğin sanitize ettiği alanlarda (rich-text); metinler `__()` ile.
8. **Bölümler:** Yeni görünüm için `views/sections/{type}.blade.php`; tema-özel ek ayar için `views/sections/{type}.json`. Yeni **bölüm tipi** (yeni veri) çekirdek işidir → `SectionType` sınıfı + PR.
9. **Doğrula:** `php artisan theme:validate gece` → `npm run build` → `php artisan test --filter=Theme` (tema duman testi otomatik kapsar) → axe/Lighthouse.
10. **Görsel:** 1600×1000 `screenshot.webp` ekle; admin'den önizle → etkinleştir.
11. **Sürümleme:** DTO sözleşmesi değişince `requires.core` aralığını güncelle; tema kendi `version`'ını semver ile artırır.

### 10.2 Kabul kriterleri

- [ ] `themes/sade` ve `themes/zarif` `theme:validate` ile hatasız; bozuk manifest anlamlı hata mesajı verir.
- [ ] Admin'den tema değiştirildiğinde (önbellek temizlemeden, yeniden build gerekmeden) ön yüz yeni temayla açılır; eski temanın ayarları korunur.
- [ ] Zarif yalnızca §6.4'teki dosyaları içerir; kategori, ürün detay, sepet, checkout, hesabım ve hata sayfaları Sade'den fallback ile **hatasız ve doğru stillenmiş** render olur.
- [ ] `sites/{code}/views` içine konan bir view, aktif temayı ezer.
- [ ] Renk/font/radius ayarları değiştiğinde CSS yeniden derlenmeden sayfaya yansır; zararlı değerler çıktıya sızmaz (test kanıtı).
- [ ] Ana sayfa bölümleri admin'de eklenir, sıralanır, gizlenir, taslakta tutulur, önizlenir, yayınlanır ve geri alınabilir; boş kurulumda `default_layout` görünür.
- [ ] Önizleme yalnızca yetkili admin tarafından görülebilir, indekslenmez, önbelleğe alınmaz.
- [ ] `npm run build` her tema için `public/build/themes/{slug}/` altında ayrı CSS/JS üretir; sayfa yalnızca aktif temanın paketlerini yükler.
- [ ] Temalarda Eloquent/sorgu kullanımı yok (Blade tarama testi yeşil).
- [ ] İki temada axe taraması 0 serious/critical ihlal; klavye ile tüm akış (menü → kategori → ürün → sepete ekle → çekmece) tamamlanabilir.
- [ ] Lighthouse mobil (FakeCatalog verisiyle, yerel üretim build'i): Performans ≥ 90, Erişilebilirlik 100; LCP ≤ 2.5 sn, CLS ≤ 0.1.
- [ ] Tema başına ilk yük paket bütçesi (CSS ≤ 30 KB, JS ≤ 70 KB gzip) aşılmıyor.
- [ ] `composer check` temiz; güvenlik incelemesi yapıldı; THEMES.md, ARCHITECTURE.md, DECISIONS.md, PLAN.md, CHANGELOG.md güncel.

### 10.3 Açık sorular

1. **Tema build stratejisi:** Tek manifest (öneri A) mı, tema başına ayrı build (B) mı? Site başına yalnızca aktif temanın derlenmesi (`STORE_THEME`'e göre) dağıtım süresini kısaltır ama admin'den tema değişimini build'e bağlar. → Öneri: A, tüm temalar her zaman derlenir.
2. **Layout'lar temaya mı bağlı olmalı?** Öneri: evet (`theme` kolonu) — bölüm desteği ve ayarları temaya göre değişir. Alternatif: temadan bağımsız tek düzen + desteklenmeyen bölümleri gizleme (tema değişince içerik taşınır). Tema değiştirirken "mevcut düzeni yeni temaya kopyala" seçeneği sunulsun mu?
3. **Kontrast ihlali:** Admin düşük kontrastlı renk seçerse **uyar** mı (öneri), **engelle** mi?
4. **Font seçimi:** Admin yalnızca temanın paketlediği fontlardan mı seçsin (öneri; performans + KVKK), yoksa geniş bir self-host font kütüphanesi mi sunulsun (her biri build'e eklenir)?
5. **Zarif başlık fontu:** Cormorant Garamond (öneri) mi, Playfair Display / EB Garamond mu? Tesbih mağazasının marka/logo çalışması var mı?
6. **DTO altyapısı:** Saf readonly sınıflar (öneri, bağımlılık yok) mı, `spatie/laravel-data` mı (TypeScript üretimi, doğrulama; ama ek bağımlılık)?
7. **Tarayıcı testi aracı:** Pest browser plugin (öneri) mi, Dusk mı? CI'da Playwright tarayıcı kurulumu Faz 16 ile uyumlu mu?
8. **Livewire `wire:navigate` (SPA hissi):** Bu fazda kapalı (öneri); Faz 15'te ölçümle karar.
9. **Tema dağıtımı:** Temalar yalnızca depo içinde mi (öneri — kod incelemesinden geçer), yoksa ileride admin'den zip yükleme olacak mı? (Yüklenen Blade = sunucuda kod çalıştırma; güvenlik açısından önerilmez.)
10. **Bölüm kapsamı:** Ana sayfa dışında (kategori sayfası üst alanı, kampanya/landing sayfaları) bölüm düzenleyici bu fazda mı, Faz 11'de mi? Veri modeli (`page` kolonu) buna hazır.
11. **Görsel regresyon testi** bu fazda mı, Faz 16'da mı?
12. **Mega menü verisi:** Menü modeli Faz 11'de; bu fazda kategori ağacından otomatik menü (öneri) yeterli mi?
