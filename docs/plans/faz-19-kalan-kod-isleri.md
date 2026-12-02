# Faz 19 — Kalan kod işleri: uygulama planı

> Üst plan: [../PLAN.md](../PLAN.md) → Faz 19 · Durum: ⚪ Bekliyor · Ön koşul: Faz 18 kod tarafı tamam

## 1. Amaç

Faz 3–18 boyunca "sonra", "bekliyor" diye bırakılan ve **dış hesap, sözleşme ya da hukuki karar gerektirmeyen** tüm kod işlerini kapatmak. Dış bağımlılığı olanlar (§4) ayrı listede kalır; karar gelince ilgili faza eklenir.

## 2. Adımlar (sırayla, her biri ayrı teslim)

| # | İş | Kapsam | Test |
|---|---|---|---|
| 19.1 | **PLAN temizliği** | Sonraki fazlarda yapıldığı hâlde işaretsiz kalan maddeler (sepet/checkout/hesap sayfaları, stok bildirimi, kargo/durum bildirimi, giriş denemesi sınırı, terk edilmiş sepet) kodla doğrulanıp işaretlenir | — |
| 19.2 | **İlgili / çapraz / üst satış** | Panelde ürün formunda üç sekmeli ilişki yöneticisi (sürükle sırala); ürün sayfasında "Birlikte iyi gider", sepette çapraz satış şeridi; ilişki yoksa aynı kategoriden yedek | Feature + sorgu bütçesi |
| 19.3 | **Ürün dışa aktarma** | `store:export-products` + panelde "CSV indir": içe aktarmayla **aynı kolonlar** (gidiş-dönüş: dışa aktar → Excel'de düzenle → içe aktar). Kuyrukta üretilir, imzalı ve süreli indirme bağlantısı | Gidiş-dönüş testi |
| 19.4 | **Zamanlanmış indirimler** | `catalog:refresh-scheduled` (5 dk): başlayan/biten indirimlerde fiyat geçmişi kaydı, `ProductPriceChanged`, önbellek ve "son 30 gün en düşük fiyat" güncel | Zaman yolculuğu testi |
| 19.5 | **Kademeli sepet indirimi** | Kampanya motoruna `tiered_subtotal` kuralı (ör. 500 ₺ → %5, 1.000 ₺ → %10); panel formu; sepette "X ₺ daha ekleyin, %10 kazanın" ipucu | Saf motor birim testleri |
| 19.6 | **Kampanya rozeti ve koşullar sayfası** | Ürün kartı/sayfasında uygulanabilir otomatik kampanya rozeti; `/kampanyalar` ve `/kampanya/{slug}` koşul sayfaları (30 gün en düşük fiyat kuralına uygun gösterim) | Feature |
| 19.7 | **Blog etiketleri** | `PostTag` + pivot, panelde etiket alanı, `/blog/etiket/{slug}`, site haritası | Feature |
| 19.8 | **Düzenlenebilir bildirim metinleri** | Panelde her bildirim için konu, giriş ve kapanış metni (izinli yer tutucular `{siparis_no}`, `{ad}`…; HTML yok); boşsa varsayılan çeviri; önizleme + test gönderimi | Yer tutucu güvenliği |
| 19.9 | **Ürün görseli yakınlaştırma** | Alpine ile hover-zoom (masaüstü) ve tam ekran galeri + kaydırma (mobil), klavye erişimi; kütüphane yok | Görsel kontrol |
| 19.10 | **Müşteri için isteğe bağlı 2FA** | Fortify TOTP + kurtarma kodları hesabım → güvenlik; yönetici panelindeki 2FA'dan bağımsız | Feature |
| 19.11 | **Sağlayıcı API'siyle iade** | iyzico ve PayTR iade uçları **resmi dokümandan doğrulanarak**; panelde "Sağlayıcıdan iade et" (tam/kısmi), idempotency anahtarı, başarısızlıkta elle iade akışı korunur (K-046). Test anahtarıyla doğrulama kullanıcıda | Http::fake sözleşme testleri |
| 19.12 | **AVIF dönüşümü** | Sunucuda Imagick + AVIF desteği varsa `<picture>` içinde AVIF kaynağı; yoksa WebP (yetenek denetimi `store:doctor`'da) | Birim |
| 19.13 | **Kalite kapıları** | Larastan seviye 7; çekirdek domain için kapsam ölçümü (pcov) ve CI'da %80 kapısı | `composer ci` |
| 19.14 | **Tarayıcı testleri** *(izin gerekir)* | Pest Browser/Playwright: misafir satın alma, giriş, panel sipariş akışı + axe erişilebilirlik taraması; Lighthouse CI. Tarayıcı indirmesi için kullanıcı izni alınır, yoksa CI'da kalır | E2E |

Her adım sonunda: CHANGELOG, PLAN işareti, gerekiyorsa DECISIONS; faz sonunda `composer ci` + güvenlik incelemesi.

## 3. Kabul kriterleri

1. §2'deki 19.1–19.13 tamam; 19.14 izin verildiyse tamam, verilmediyse CI'da çalışacak şekilde hazır.
2. Yeni her uç FormRequest + Policy ile korunuyor; para işlemleri `Money` ile.
3. `composer ci` temiz, sorgu bütçesi testleri geçiyor.

## 4. Kodla kapatılamayan (dış bağımlılık) — bekleyen

| Madde | Neden bekliyor |
|---|---|
| Hata izleme (Sentry/Nightwatch) | Hesap + DSN; karar verilince 1 adımlık iş (EU bölgesi, PII maskeleme, sürüm etiketi) |
| Sosyal giriş (Google/Apple) | Geliştirici hesapları ve anahtarlar |
| İYS API, İleti Merkezi sürücüsü | Resmî doküman + hesap |
| Kargo entegrasyonları, e-Arşiv/e-Fatura | Firma sözleşmeleri, entegratör seçimi |
| İlçe/mahalle veri seti | Lisans kararı |
| Bounce/şikâyet webhook'u | E-posta sağlayıcı seçimi |
| Tam sayfa önbellek, tenancy | Ölçüm/ihtiyaç doğunca (K-076, K-082) |
| Çok dilli içerik, hreflang | İkinci dil açılınca |
