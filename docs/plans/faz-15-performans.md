# Faz 15 — Performans ve ölçeklenme: uygulama planı

> Üst plan: [../PLAN.md](../PLAN.md) → Faz 15 · Mimari: [../ARCHITECTURE.md](../ARCHITECTURE.md) · Tema: [../THEMES.md](../THEMES.md)
> Durum: ⚪ Bekliyor · Ön koşul: Faz 4 (katalog), 5 (tema), 6 (sepet) çalışır durumda; Faz 14 CSP kuralları (önbelleklenen sayfalarda nonce sorunu bu fazda çözülür).

---

## 1. Amaç ve kapsam

Mağazanın **mobilde hızlı**, sunucuda **ucuz** ve trafik artışında **öngörülebilir** çalışmasını sağlamak. Önce ölçmek, sonra optimize etmek: her iyileştirme bir metrikle (TTFB, sorgu sayısı, LCP, p95 yanıt süresi) gerekçelendirilir.

**Hedefler (PLAN.md'den, ölçülebilir hâle getirildi)**

| Metrik | Hedef | Ölçüm |
|---|---|---|
| LCP (mobil, p75) | < 2.5 s | Lighthouse CI + gerçek kullanıcı (RUM, `web-vitals`) |
| CLS (p75) | < 0.1 | aynı |
| INP (p75) | < 200 ms | RUM |
| Lighthouse mobil (Performans, SEO, Erişilebilirlik, En İyi Uygulamalar) | ≥ 90 | Lighthouse CI (ana sayfa, kategori, ürün, sepet) |
| TTFB (önbellekli misafir sayfası) | < 200 ms | k6 / Cloudflare analytics |
| TTFB (önbelleksiz ürün sayfası, sunucu) | p95 < 400 ms | k6 |
| Sayfa başına SQL sorgusu | ≤ 25, N+1 yok | Debugbar / test assertion'ı |
| Yük testi | 2 vCPU/4 GB sunucuda 50 eşzamanlı kullanıcı, hata oranı < %1 | k6 |

**Kapsam içi:** sorgu optimizasyonu ve indeksler, uygulama önbelleği (etiketli), misafir tam sayfa önbelleği, görsel hattı (WebP/AVIF, `srcset`), CDN/medya diski, ön yüz varlık optimizasyonu, PHP çalışma zamanı ayarları (OPcache, phpredis), Octane değerlendirmesi, kuyruk/Horizon ayarı, ölçüm altyapısı.
**Kapsam dışı:** Meilisearch'e geçiş (eşik kriteri burada tanımlanır, kurulum ayrı iş), çok sunuculu yatay ölçek (Faz 17 dağıtım tasarımıyla birlikte).

---

## 2. Araçlar ve paketler

| Araç | Amaç | Gerekçe |
|---|---|---|
| `Model::shouldBeStrict()` (mevcut) | Geliştirmede lazy loading → istisna | Zaten açık; testlerde de açık kalır, N+1 testte yakalanır. |
| **barryvdh/laravel-debugbar** (dev) | Sorgu sayısı, süre, view render | Yerelde anlık görünürlük. Alternatif: Laravel Telescope (daha ağır; yalnızca yerel). |
| `DB::listen` tabanlı test yardımcısı | Sorgu bütçesi assertion'ı | `expectQueryCount(<= 25)` Pest expectation'ı — regresyonu CI'da yakalar. |
| **spatie/laravel-responsecache** | Misafirler için tam sayfa önbellek | Laravel'e yerel, etiketli temizleme, `CacheProfile` ile kural. Alternatif: yalnızca Cloudflare edge cache (daha hızlı ama temizleme/kişiselleştirme zor) — ikisi birlikte kullanılabilir (§3.3). |
| Redis etiketli cache | Ayar, menü, kategori ağacı, ürün listeleri | `Cache::tags()` Redis'te destekli; site öneki Faz 17'de. |
| **spatie/laravel-medialibrary** (mevcut) + **spatie/image** (Imagick sürücüsü) | WebP/AVIF dönüşüm, responsive images | Zaten kurulu; AVIF için Imagick (libheif) gerekir, GD AVIF'te yavaş/kısıtlı. |
| **Cloudflare R2** (veya S3 uyumlu) + CDN | Medya dağıtımı | Çıkış (egress) ücreti yok; `league/flysystem-aws-s3-v3` ile S3 sürücüsü. |
| **phpredis** eklentisi | Redis istemcisi | predis'ten belirgin hızlı (K-008 geçişi öngörüyordu); canlı sunucuda eklenti kurulabilir → `REDIS_CLIENT=phpredis`. |
| OPcache + JIT, `php artisan optimize` | PHP çalışma zamanı | Sıfır kod değişikliği, en büyük kazanç. |
| **Laravel Octane** (FrankenPHP) | Uygulamayı bellekte tutma | **Değerlendirme** — §4; karar ölçüme bağlı. |
| **Lighthouse CI** (`treosh/lighthouse-ci-action`) | Puan regresyonu | Faz 16 CI'ya bağlanır, bütçe dosyası (`lighthouserc.json`). |
| **k6** | Yük testi | Betik tabanlı, CI'da da çalışır; Docker imajı ile kurulumsuz. |
| `web-vitals` (npm, ~2 KB) | RUM | Çerezsiz, kişisel veri içermeyen metrik → kendi uç noktamıza veya hata izleme servisine (Faz 18). |
| Laravel Pulse / Nightwatch | Canlıda yavaş sorgu/istek izleme | Seçim Faz 18'de (Sentry/Nightwatch karşılaştırması); bu faz ölçüm noktalarını hazırlar. |

---

## 3. Yapılandırma örnekleri

### 3.1 Sorgu bütçesi ve N+1

```php
// tests/Pest.php
expect()->extend('toRunQueriesAtMost', function (int $max) {
    $count = 0;
    DB::listen(function () use (&$count) { $count++; });
    ($this->value)();
    expect($count)->toBeLessThanOrEqual($max);
    return $this;
});

// tests/Feature/Performance/QueryBudgetTest.php
it('renders a category page within the query budget', function () {
    $category = Category::factory()->hasProducts(24)->create();
    expect(fn () => $this->get(route('category.show', $category))->assertOk())
        ->toRunQueriesAtMost(25);
});
```

İndeks kontrol listesi (Faz 4 şemasında doğrulanır):

| Tablo | İndeks |
|---|---|
| `products` | `(status, published_at)`, `slug` unique, `(brand_id)` |
| `category_product` | `(category_id, product_id)` birincil, `(product_id)` |
| `product_variants` | `(product_id)`, `sku` unique |
| `product_attribute_values` | `(attribute_id, value_id, product_id)` — filtreleme |
| `orders` | `(customer_id, created_at)`, `(status, created_at)`, `number` unique |
| `cart_items` | `(cart_id)` |
| `activity_log` | `(subject_type, subject_id)`, `created_at` (temizlik için) |

Yavaş sorgu: canlıda MySQL `long_query_time = 0.5` + `log_queries_not_using_indexes` (kısa süreli); `EXPLAIN` ile kategori filtre sorgusu kontrol edilir.

### 3.2 Uygulama önbelleği

```php
// app/Support/Cache/CacheKeys.php — tek yerde anahtar ve etiket adları
final class CacheKeys
{
    public const TAG_CATALOG = 'catalog';
    public const TAG_MENU = 'menu';
    public const TAG_SETTINGS = 'settings';

    public static function categoryTree(string $locale): string { return "category-tree:{$locale}"; }
    public static function menu(string $location, string $locale): string { return "menu:{$location}:{$locale}"; }
}

// Okuma (Action/Query sınıfında)
Cache::tags([CacheKeys::TAG_CATALOG])->flexible(
    CacheKeys::categoryTree(app()->getLocale()),
    [now()->addMinutes(10), now()->addHour()],   // stale-while-revalidate
    fn () => CategoryTreeQuery::build(),
);

// Temizleme: model olayları → tek listener
Event::listen([CategorySaved::class, ProductSaved::class], fn () => Cache::tags([CacheKeys::TAG_CATALOG])->flush());
```

| Veri | TTL | Temizleme |
|---|---|---|
| Ayarlar (spatie settings) | süresiz | `SETTINGS_CACHE_ENABLED=true` (mevcut), kayıtta otomatik |
| Menüler | 1 saat (flexible) | Menü kaydı |
| Kategori ağacı | 1 saat (flexible) | Kategori kaydı |
| Kategori ürün listesi (sayfa 1–3, varsayılan sıralama) | 10 dk | Ürün/stok/fiyat değişimi |
| Ürün detay view-model | 10 dk | Ürün/varyant/stok değişimi |
| Kampanya kuralları | 5 dk | Kampanya kaydı |
| Sepet, fiyat hesabı, stok kontrolü | **önbelleklenmez** | — |

> Kural: önbellekteki fiyat **yalnızca gösterim** içindir; sepet ve checkout her zaman sunucuda yeniden hesaplar (SECURITY.md fiyat bütünlüğü).

### 3.3 Misafir tam sayfa önbelleği

```php
// app/Support/Cache/GuestPageCacheProfile.php
final class GuestPageCacheProfile extends BaseCacheProfile
{
    public function shouldCacheRequest(Request $request): bool
    {
        $hasCart = $request->hasSession() && $request->session()->has('cart_id');

        return $request->isMethod('GET')
            && $request->user() === null
            && ! $hasCart                                   // sepeti olan misafir hariç (ilk sürüm; §8)
            && $request->routeIs('home', 'category.show', 'product.show', 'page.show', 'post.*')
            && ! $request->query->has('preview');
    }

    public function shouldCacheResponse(Response $response): bool
    {
        return $response->isSuccessful() && ! $response->headers->has('Set-Cookie-Private');
    }
}
```

Dinamik parçalar (sepet sayacı, CSRF token, "giriş yap/hesabım" bağlantısı) sayfaya **gömülmez**; sayfa yüklendikten sonra Livewire `lazy` bileşeni veya küçük bir `GET /oturum/durum` JSON uç noktasıyla doldurulur.

**CSP nonce çakışması:** önbelleğe alınmış HTML aynı nonce'u tekrar eder → nonce'un anlamı kalmaz. Çözüm seçenekleri:
1. Önbellekten dönen yanıtta nonce'u yeniden yazan `ReplaceCachedNonce` middleware'i (spatie/laravel-responsecache `replacers` mekanizması) — **öneri**.
2. Önbellekli sayfalarda nonce yerine hash tabanlı CSP (`'sha256-…'`) — yalnızca sabit satır içi script varsa.

Cloudflare katmanı (isteğe bağlı, Faz 18'de açılır): `Cache-Control: public, s-maxage=300` yalnızca çerezsiz misafir isteklerinde; Cloudflare Cache Rule ile `laravel_session`/`tesbih_session` çerezi olan istekler bypass. Temizleme: ürün kaydında Cloudflare API ile URL bazlı purge (kuyrukta).

### 3.4 Görsel hattı

```php
// Product modeli (medialibrary)
public function registerMediaConversions(?Media $media = null): void
{
    $this->addMediaConversion('card')->fit(Fit::Crop, 600, 600)->format('webp')->quality(80)->withResponsiveImages()->queued();
    $this->addMediaConversion('card-avif')->fit(Fit::Crop, 600, 600)->format('avif')->quality(60)->queued();
    $this->addMediaConversion('detail')->fit(Fit::Max, 1600, 1600)->format('webp')->quality(82)->withResponsiveImages()->queued();
    $this->addMediaConversion('detail-avif')->fit(Fit::Max, 1600, 1600)->format('avif')->quality(62)->queued();
    $this->addMediaConversion('thumb')->fit(Fit::Crop, 160, 160)->format('webp')->nonQueued(); // panel önizleme
}
```

Tema bileşeni (çekirdek, `<x-picture>`):

```blade
<picture>
    <source type="image/avif" srcset="{{ $media->getSrcset($avif) }}" sizes="{{ $sizes }}">
    <img src="{{ $media->getUrl($webp) }}" srcset="{{ $media->getSrcset($webp) }}" sizes="{{ $sizes }}"
         width="{{ $w }}" height="{{ $h }}" alt="{{ $alt }}"
         loading="{{ $priority ? 'eager' : 'lazy' }}" fetchpriority="{{ $priority ? 'high' : 'auto' }}" decoding="async">
</picture>
```

- LCP görseli (ürün detay ilk görsel, ana sayfa ilk slider karesi) `priority` + `<link rel="preload" as="image" imagesrcset=…>`.
- `width`/`height` her zaman verilir (CLS).
- Dönüşümler `media` kuyruğunda (Horizon'da ayrı supervisor, düşük öncelik).
- Mevcut medya için `php artisan media-library:regenerate --only-missing`.

### 3.5 Medya diski ve CDN

```php
// config/filesystems.php
'r2' => [
    'driver' => 's3',
    'key' => env('R2_ACCESS_KEY_ID'),
    'secret' => env('R2_SECRET_ACCESS_KEY'),
    'region' => 'auto',
    'bucket' => env('R2_BUCKET'),
    'endpoint' => env('R2_ENDPOINT'),
    'url' => env('MEDIA_CDN_URL'),            // https://cdn.tesbih.com
    'use_path_style_endpoint' => true,
    'visibility' => 'public',
    'throw' => true,
],
```

```dotenv
MEDIA_DISK=r2            # yerelde: public
MEDIA_CDN_URL=
R2_ACCESS_KEY_ID=
R2_SECRET_ACCESS_KEY=
R2_BUCKET=
R2_ENDPOINT=
```

- Kovadaki yol öneki site kodu: `{STORE_CODE}/…` (tek kova, çok site mümkün; Faz 17).
- Önbellek başlığı: dönüşümler değişmez dosya adıyla → `Cache-Control: public, max-age=31536000, immutable`.
- Orijinaller özel diskte kalır (Faz 14).

### 3.6 Ön yüz varlıkları

- Tema başına Vite girişi (Faz 5) — her sayfa yalnızca kendi temasının CSS/JS'ini yükler.
- Yazı tipleri: kendi sunucumuzdan (Google Fonts CDN yok → KVKK + CSP), `woff2`, alt küme (Latin + Türkçe), `font-display: swap`, ana yazı tipine `preload`.
- Kritik olmayan JS (`web-vitals`, galeri zoom) dinamik `import()`.
- Tailwind 4 otomatik içerik taraması — tema klasörleri `@source` ile eklenir, kullanılmayan CSS çıkmaz.
- Bütçe (`lighthouserc.json`): ilk yüklemede JS ≤ 120 KB (gzip), CSS ≤ 40 KB, toplam görsel ≤ 600 KB (ürün sayfası).

### 3.7 PHP çalışma zamanı (sunucu şablonu, Faz 17'ye girdi)

```ini
; php.ini (canlı)
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=32
opcache.max_accelerated_files=40000
opcache.validate_timestamps=0        ; dağıtımda php-fpm reload ile sıfırlanır
opcache.jit=tracing
opcache.jit_buffer_size=64M
realpath_cache_size=4096K
realpath_cache_ttl=600
```

Dağıtım adımı: `php artisan optimize` (config, route, event, view önbellekleri) + `php artisan filament:optimize` (Faz 3) + `php artisan icons:cache`.

### 3.8 Kuyruk / Horizon

```php
// config/horizon.php — production
'supervisor-default' => ['queue' => ['high', 'default'], 'balance' => 'auto', 'minProcesses' => 1, 'maxProcesses' => 4, 'tries' => 3, 'timeout' => 60],
'supervisor-media'   => ['queue' => ['media'], 'maxProcesses' => 2, 'timeout' => 300, 'memory' => 512],
'supervisor-mail'    => ['queue' => ['mail', 'notifications'], 'maxProcesses' => 2, 'timeout' => 30],
```

Ağır işler kuyruğa: görsel dönüşüm, e-posta/SMS, feed (Merchant XML) üretimi, sitemap, toplu içe aktarma, Cloudflare purge, terk edilmiş sepet taraması.

---

## 4. Laravel Octane değerlendirmesi

| Ölçüt | PHP-FPM + OPcache (mevcut varsayım) | Octane + FrankenPHP | Octane + Swoole/OpenSwoole | Octane + RoadRunner |
|---|---|---|---|---|
| Kurulum | Her hostta hazır (Forge/Ploi varsayılanı) | Tek binary, Caddy dahili, HTTP/3, Docker'da çok kolay | PECL eklentisi; Forge destekli | Go binary |
| Beklenen kazanç | Taban çizgi | Önyükleme maliyeti kalkar: tipik 2–4× istek/sn, TTFB −20…50 ms | Benzer + coroutine | Benzer |
| Risk | Düşük | Durum sızıntısı (singleton, statik), bellek artışı | Aynı + eklenti uyumluluğu | Aynı |
| Livewire/Filament uyumu | Tam | Resmî olarak destekli; 3. parti paketler test edilmeli | Aynı | Aynı |
| Çoklu site (aynı sunucu) | Site başına FPM havuzu, basit | Site başına ayrı Octane süreci (bellek × site sayısı) | Aynı | Aynı |

**Projedeki hazırlık:** `Store` zaten `scoped` (AppServiceProvider) — Octane'e uygun. Kontrol edilecekler: spatie/laravel-settings önbelleği (istekler arası kalıcı olmalı mı?), `ThemeManager` (istek başı), statik özellik kullanan sınıflar (arch testi: `App\` altında `static` mutable özellik yok), medialibrary, permission önbelleği (`PermissionRegistrar` — Octane'de `forgetCachedPermissions` olayları).

**Karar süreci (adımlar §5.6):** staging'de aynı k6 senaryosu FPM ve FrankenPHP ile koşulur. **Octane'e geçiş ancak** (a) önbelleksiz ürün sayfasında p95 TTFB ≥ %30 iyileşirse, (b) 24 saatlik soak testinde bellek sızıntısı yoksa, (c) tüm test paketi `OCTANE=1` ile (durum sızıntısı testleri dahil) geçerse yapılır. Aksi hâlde FPM kalır, Octane Faz 17 Docker seçeneğinde isteğe bağlı olarak sunulur. Sonuç **K-0xx karar kaydı** olarak yazılır.

> Beklenti: misafir trafiğin büyük kısmı tam sayfa önbellekten/Cloudflare'den döneceği için Octane'in toplam etkisi sınırlı olabilir; asıl kazanç sepet/checkout/panel gibi önbelleklenemeyen isteklerde.

---

## 5. Uygulama adımları

### 5.1 Ölçüm altyapısı (önce ölç)
- [ ] `barryvdh/laravel-debugbar` (dev) kur; yalnızca `APP_DEBUG=true` + yerel ortamda
- [ ] `toRunQueriesAtMost` Pest expectation'ı; ana sayfa, kategori, ürün, sepet, hesabım için sorgu bütçe testleri
- [ ] k6 senaryoları: `tests/Load/browse.js` (ana sayfa → kategori → ürün), `checkout.js` (sepete ekle → checkout adımları, ödeme mock)
- [ ] Demo veri ile **taban çizgi** ölçümü (1 000 ürün, 50 kategori, 5 000 sipariş seeder'ı) → sonuçları bu dosyanın §9 tablosuna yaz
- [ ] `lighthouserc.json` (4 sayfa, mobil, bütçeler) — Faz 16 CI'ya bağlanacak
- [ ] RUM: `web-vitals` → `POST /rum` (örneklemeli, çerezsiz, IP saklanmaz) veya hata izleme servisi (Faz 18 kararına göre)

### 5.2 Veritabanı
- [ ] Tüm listeleme sorgularında eager loading (`with`, `withCount`, `loadMissing`); view-model'ler ilişki erişimini önceden yükler
- [ ] §3.1 indeks listesini migration'larla doğrula/ekle; kategori filtre sorgusunu `EXPLAIN` ile kontrol et
- [ ] Büyük listeler: `cursorPaginate` (sonsuz kaydırma) / `simplePaginate` (toplam sayı gerekmezse)
- [ ] Panel tabloları (Filament) için `->deferLoading()` ve indeksli sıralama alanları
- [ ] `activity_log`, `jobs_failed`, terk edilmiş sepet için budama (`model:prune`, `activitylog:clean`) zamanla

### 5.3 Uygulama önbelleği
- [ ] `CacheKeys` sınıfı ve etiket sabitleri
- [ ] Menü, kategori ağacı, kategori listesi, ürün view-model önbellekleri (`Cache::flexible`)
- [ ] Model olaylarından tek noktadan etiket temizleme listener'ı; testle doğrula (ürün güncellenince eski fiyat görünmez)
- [ ] `REDIS_CLIENT=phpredis` canlı geçiş (sunucuda eklenti) — K-008'e not

### 5.4 Tam sayfa önbellek
- [ ] `spatie/laravel-responsecache` kur, `GuestPageCacheProfile` yaz
- [ ] Dinamik parçaları (sepet sayacı, kullanıcı menüsü, CSRF) sayfa sonrası yükleme bileşenlerine ayır
- [ ] CSP nonce yeniden yazma (`replacers`) — Faz 14 CSP testleri önbellekli yanıtta da geçmeli
- [ ] Etiketli temizleme: ürün/kategori/sayfa/tema ayarı değişiminde ilgili URL'ler
- [ ] Admin ayarı: "Tam sayfa önbellek" aç/kapat + "Önbelleği temizle" butonu (Filament)

### 5.5 Görsel, CDN, ön yüz
- [ ] Imagick (libheif/AVIF) sunucu gereksinimi → Faz 17 sunucu şablonuna ekle; yoksa yalnızca WebP'ye düşen yapılandırma
- [ ] Medialibrary dönüşümleri (card/detail × webp/avif, responsive) + `<x-picture>` bileşeni
- [ ] LCP görseli için `fetchpriority="high"` + preload; tüm `<img>`'lerde boyut
- [ ] `r2` diski, `MEDIA_DISK`, `MEDIA_CDN_URL`; site öneki; `immutable` önbellek başlığı
- [ ] Yazı tiplerini yerel `woff2` alt kümelerine taşı, preload
- [ ] Vite: tema başına giriş, dinamik import, bütçe kontrolü

### 5.6 Çalışma zamanı ve Octane
- [ ] OPcache/JIT/realpath ayarlarını sunucu şablonuna yaz; dağıtıma `php artisan optimize` ekle
- [ ] Horizon supervisor'larını kuyruk türüne göre ayır (default/media/mail)
- [ ] Arch testi: `App\` altında değişebilir statik özellik yok
- [ ] Staging'de Octane + FrankenPHP denemesi: aynı k6 senaryosu, 24 saat soak, bellek grafiği
- [ ] Octane kararı → DECISIONS.md (K-0xx), sonucu Faz 17 dağıtım seçeneklerine yansıt

### 5.7 Doğrulama ve kapanış
- [ ] Hedef tablosundaki tüm metrikleri yeniden ölç, §9 tablosunu doldur
- [ ] Meilisearch eşiği kararı: ürün sayısı > 5 000 **veya** arama p95 > 300 ms → Scout + Meilisearch işi açılır
- [ ] ARCHITECTURE.md (önbellek katmanları), THEMES.md (`<x-picture>`, Alpine CSP, dinamik parçalar), CHANGELOG.md, PLAN.md güncelle

---

## 6. Kabul kriterleri

1. Lighthouse CI (mobil): ana sayfa, kategori, ürün, sepet sayfalarında 4 kategoride **≥ 90**; bütçe aşımı yok.
2. Staging RUM/Lighthouse: LCP < 2.5 s, CLS < 0.1, INP < 200 ms (p75).
3. Sorgu bütçe testleri CI'da geçiyor; `preventLazyLoading` ile hiçbir feature testi istisna atmıyor.
4. k6: 50 eşzamanlı kullanıcı, 10 dk, hata < %1, önbelleksiz ürün sayfası p95 TTFB < 400 ms, önbellekli misafir sayfası < 200 ms.
5. Ürün fiyatı/stok değiştiğinde misafir sayfasında eski değer **en geç 1 dk** içinde kaybolur (etiketli temizleme testi); sepet/checkout fiyatı her zaman güncel.
6. Önbellekli sayfa yanıtlarında CSP nonce her istekte farklı.
7. Tüm ürün görselleri AVIF/WebP + `srcset` + boyut nitelikleriyle sunuluyor; medya CDN alan adından geliyor.
8. Octane kararı ölçüm verisiyle karar kaydına yazıldı.

---

## 7. Test planı

| Tür | Test |
|---|---|
| Feature | Sorgu bütçesi (5 sayfa), N+1 (strict mode) |
| Feature | Önbellek temizleme: ürün güncelle → kategori/ürün önbelleği boş; menü kaydet → menü önbelleği boş |
| Feature | Response cache: misafir GET önbellekten; giriş yapmış kullanıcı, POST, `?preview`, sepeti olan misafir önbelleğe girmez |
| Feature | Önbellekli yanıtta CSP nonce yenileniyor; CSRF token sayfaya gömülü değil |
| Feature | `<x-picture>` çıktısı: `source[type=image/avif]`, `width/height`, `loading` |
| Unit | `CacheKeys`, `GuestPageCacheProfile` kuralları |
| Arch | Statik değişebilir durum yok (Octane hazırlığı); `Cache::` çağrıları yalnızca `CacheKeys` anahtarlarıyla |
| Yük | k6 browse + checkout (staging), soak 24 saat (Octane denemesi) |
| Lighthouse CI | 4 sayfa × mobil, bütçe dosyası |
| Manuel | WebPageTest (İstanbul lokasyonu, 4G), Chrome DevTools performans izi |

---

## 8. Açık sorular

1. **Sepeti olan misafirler** tam sayfa önbellekten yararlansın mı? (Öneri: evet, sepet sayacı ayrı yüklendiği için güvenli — ama ilk sürümde hariç tutup ölçmek daha temkinli.)
2. **Cloudflare edge HTML önbelleği** açılsın mı, yoksa yalnızca uygulama içi response cache mi? (Edge önbellek en hızlısı ama temizleme için Cloudflare API anahtarı gerekir.)
3. **Medya depolama:** Cloudflare R2 uygun mu, yoksa sunucu diski + Cloudflare önbelleği ile mi başlansın? (Az ürünle başlıyorsa ikincisi yeterli.)
4. **Sunucu boyutu:** ilk site için 2 vCPU / 4 GB hedefi gerçekçi mi, bütçe aralığı nedir?
5. **RUM verisi** nereye gitsin: kendi veritabanımız mı, Faz 18'de seçilecek izleme servisi mi?
6. **Octane:** ölçüm olumlu çıksa bile işletme basitliği için FPM'de kalmayı tercih eder misiniz?

---

## 9. Ölçüm kayıtları (uygulama sırasında doldurulacak)

| Tarih | Ortam | Sayfa | TTFB p95 | LCP | Sorgu | Not |
|---|---|---|---|---|---|---|
| — | — | — | — | — | — | Taban çizgi |
