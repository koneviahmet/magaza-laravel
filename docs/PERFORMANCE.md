# Performans

Önce ölç, sonra iyileştir. Ayrıntılı plan: [plans/faz-15-performans.md](plans/faz-15-performans.md)

## Ölçümler (2026-11-30, yerel geliştirme, örnek katalog)

Sunucu tarafı (sıcak önbellek, `php artisan optimize` ile):

| Sayfa | SQL sorgusu | DB süresi | Toplam sunucu süresi |
|---|---|---|---|
| Ana sayfa | 17 | 13 ms | 31 ms |
| Kategori | 19 | 15 ms | 32 ms |
| Ürün | 24 | 17 ms | 33 ms |
| Arama | 14 | 9 ms | 24 ms |
| Blog yazısı | 11 | 5 ms | 13 ms |
| Sepet | 7 | 3 ms | 10 ms |

Tüm sorgular indeksli ve 1–2 ms altında. Sorgu sayısı katalog büyüdükçe artmaz (QueryBudgetTest: 3 ve 15 ürünle aynı sayı).

Tarayıcı (mobil 375×812, yerel, dev sunucu — sıkıştırmasız):

| Kategori sayfası | Önce | Sonra |
|---|---|---|
| Aktarılan toplam | 827 KB | 262 KB |
| JavaScript | 596 KB (Livewire, hata ayıklama derlemesi) | 43 KB (Alpine; gzip 15,6 KB) |
| LCP | 340 ms | 164 ms |
| CLS | 0 | 0 |

> Lighthouse bu ortamda çalıştırılamadı (izin kısıtı); canlı benzeri ortamda Faz 16 CI'da (Lighthouse CI) ölçülecek. Hedefler: LCP < 2,5 s, CLS < 0,1, INP < 200 ms, mobil puan ≥ 90.

## Kural ve araçlar

- **N+1:** geliştirme ve testlerde `Model::shouldBeStrict()` tembel yüklemeyi istisnaya çevirir. Döngü içindeki açık sorgular için `countQueries()` yardımcısı ve `tests/Feature/Performance/QueryBudgetTest.php` (sayfa başına ≤ 30 sorgu, katalog büyüdükçe sabit).
- **Önbellek:** ayarlar (Redis + istek içi memo), kategori menüsü, panel menüleri, ana sayfa bölümleri. Sepet, fiyat ve stok **önbelleklenmez**. Ek sorgu önbelleği ölçüm gerektirmediği için eklenmedi (K-076).
- **Görseller:** WebP dönüşümleri `thumb` (400 kare), `square` (800 kare), `large` (1600); ürün kartı ve ürün sayfası `srcset`/`sizes`; `width`/`height` (CLS), ilk görsel `fetchpriority="high"`, diğerleri `loading="lazy"`. Dönüşümler `media` kuyruğunda (ayrı Horizon gözetmeni).
- **JavaScript:** mağazada yalnızca Alpine (`resources/js/storefront.js`); Livewire paketi yalnızca yönetim panelinde (K-075).
- **Medya CDN:** `MEDIA_DISK=s3` + `AWS_URL` (S3 uyumlu / Cloudflare R2); CSP `img-src` medya kökenini otomatik ekler.

## Canlı çalışma ortamı kontrol listesi (Faz 17–18)

- [ ] `php artisan optimize` (config, route, view, event önbellekleri) her dağıtımda; `php artisan filament:optimize`
- [ ] OPcache açık: `opcache.enable=1`, `opcache.memory_consumption=256`, `opcache.max_accelerated_files=20000`, `opcache.validate_timestamps=0` (dağıtımda PHP-FPM yeniden yüklenir)
- [ ] `REDIS_CLIENT=phpredis` (eklenti kurulu), `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `QUEUE_CONNECTION=redis`
- [ ] Horizon çalışıyor (`default` + `media` gözetmenleri), `php artisan schedule:work` veya cron
- [ ] Web sunucusunda gzip/brotli; `/build/*` için `Cache-Control: public, max-age=31536000, immutable` (dosya adları sürümlü)
- [ ] `APP_DEBUG=false` (Livewire paneli küçültülmüş paketi kullanır)
- [ ] Medya CDN (isteğe bağlı) ve görsel dönüşümleri tamam (`php artisan media-library:regenerate --only-missing`)

## Değerlendirilen ama ertelenenler

| Konu | Karar | Gerekçe |
|---|---|---|
| Misafir tam sayfa önbelleği | Ertelendi (K-076) | Sunucu süresi ~30 ms; sayfalarda CSRF belirteci, CSP nonce'u, sepet sayısı ve çerez bandı kişiye özel — yanlış içerik riski kazançtan büyük. Trafik artarsa `spatie/laravel-responsecache` + nonce/CSRF değiştiricileriyle. |
| Laravel Octane | Ertelendi | Kazanç bu ölçekte küçük; bellekte kalan durum (Store, tema, ayar memo) ek denetim ister. 50+ eşzamanlı kullanıcıda yeniden ölçülecek. |
| AVIF | Ertelendi | GD AVIF üretimi yavaş; WebP yeterli. Imagick + libheif olan sunucuda eklenebilir. |

## AVIF (Faz 19.12)

- Sunucuda AVIF destekli GD/Imagick varsa ürün görselleri WebP'ye ek olarak AVIF de üretilir (`MEDIA_AVIF=auto`); tarayıcı `<picture>` ile desteklediğini seçer. AVIF aynı kalitede WebP'den genellikle daha küçüktür; kodlaması daha fazla CPU harcar — `media` kuyruğu ayrı Horizon gözetmeninde (Faz 15) çalışır.
- Var olan görseller için: `php artisan media-library:regenerate --only-missing` (yoğun olmayan saatte).

## Tema ve eklenti katmanı (Faz 21–22)

- Kanca ve kısa kod kayıtları istek başına bellekte; `theme.php` her istekte bir kez `require` edilir (opcache).
- Bölge blokları `block.json` `cache` saniyesiyle önbelleklenebilir (yalnızca "herkes" kitlesinde; anahtar tema revizyonunu içerir).
- Eklenti keşfi: her istekte `plugins/*/plugin.json` ve `storage/app/plugins/*/plugin.json` taranır (eklenti yoksa ayar bile okunmaz); etkin liste önbellekli ayarlardan. Onlarca eklentide keşif önbelleği gerekirse eklenir.
- Etkin eklenti sayısı her isteğin sağlayıcı sayısını artırır: yalnızca kullanılan eklentileri etkin tutun.

