# Teknik Mimari

## Teknoloji yığını

| Katman | Seçim | Neden |
|---|---|---|
| Dil / Framework | PHP 8.3+ (geliştirme: 8.6), **Laravel 13** | İstenen backend; geniş ekosistem |
| Veritabanı | MySQL 8 (veya PostgreSQL 16) | Hosting'lerde yaygın, güçlü |
| Önbellek / Kuyruk / Oturum | Redis (predis) + Laravel Horizon; oturumlar şifreli | Hızlı, kuyruk izlenebilir |
| Yönetim paneli | **Filament** | Laravel'e yerel, hızlı geliştirme, sade ve kullanışlı arayüz |
| Mağaza önyüzü | **Blade + Livewire 4 + Alpine.js** | SEO dostu sunucu tarafı render; tema değiştirmek kolay (view klasörleri) |
| CSS | **Tailwind CSS 4** + CSS değişkenleri | Tema renkleri/yazı tipleri ayarlardan değişebilir |
| Derleme | Vite 8 (tema başına giriş noktası), Node `.nvmrc` | Her tema kendi CSS/JS paketini üretir |
| Arama | DB → ileride Laravel Scout + Meilisearch | Başlangıçta basit, büyüyünce ölçeklenir |
| Medya | spatie/laravel-medialibrary, S3/R2 uyumlu disk | Görsel dönüşümleri, CDN |
| Kimlik doğrulama | Laravel Fortify (+ 2FA) | Başsız (headless) — temalar kendi ekranlarını çizer |
| Test / Kalite | Pest 5, Larastan, Pint, Rector | Kalite güvencesi |

## Çoklu site yaklaşımı

**Önerilen (başlangıç):** *Tek kod tabanı, site başına ayrı kurulum.*

```
 git deposu (çekirdek)
        │
        ├── tesbih.com     → kendi .env, kendi veritabanı, tema: "zarif"
        ├── ornek2.com     → kendi .env, kendi veritabanı, tema: "sade"
        └── ornek3.com     → ...
```

- Her sitenin verisi tamamen ayrı (güvenlik ve yedekleme kolaylığı).
- Site farkları **kodda değil**, veritabanı ayarlarında + seçilen temada + isteğe bağlı `sites/{site}/` override klasöründe tutulur.
- Çekirdek güncellendiğinde tüm sitelere aynı sürüm dağıtılır.

**İleri aşama (isteğe bağlı):** Tek kurulumdan çok mağaza (SaaS tipi) gerekirse `stancl/tenancy` ile alan adına göre tenant çözümleme eklenir. Mimari bu geçişi engellemeyecek şekilde kurulur (ayarlar ve tema seçimi zaten "site" kavramı üzerinden okunur).

## Klasör yapısı (hedef)

```
app/
  Domain/                 # İş mantığı — framework'e minimum bağımlı
    Catalog/              # Category, Product, Variant, Attribute, Brand, Stock
    Cart/
    Checkout/
    Order/
    Customer/
    Payment/              # PaymentGateway arayüzü + Drivers/ (Iyzico, PayTR, BankTransfer, COD)
    Shipping/             # ShippingMethod arayüzü + hesaplayıcılar
    Promotion/            # Coupon, Campaign, kural motoru
    Content/              # Page, Post, Menu, Banner
    Shared/               # Money, Address, ortak value object'ler
  Filament/               # Yönetim paneli kaynakları
  Http/                   # Controller, FormRequest, Middleware
  Livewire/               # Mağaza önyüzü bileşenleri (tema bağımsız mantık)
  Support/
    Theme/                # ThemeManager, ThemeServiceProvider
    Settings/
themes/
  sade/                   # Varsayılan tema
  zarif/                  # İkinci tema
sites/                    # (isteğe bağlı) siteye özel override'lar
docs/
```

Her domain klasörü içinde: `Models/`, `Actions/` (tek iş yapan sınıflar, örn. `PlaceOrderAction`), `Events/`, `Data/` (DTO), `Enums/`.

## Çekirdek bileşenler (Faz 2)

| Bileşen | Yer | Görev |
|---|---|---|
| `Store` | `app/Support/Store/Store.php` | Aktif sitenin tek erişim noktası (`store()`): ad, para birimi, tema, diller, sipariş öneki |
| Ayarlar | `app/Settings/*` | DB'de, önbellekli; `general`, `commerce`, `seo`, `mail` grupları |
| `Money` | `app/Domain/Shared/ValueObjects/Money.php` | Para hesapları (`money(12990)`) |
| `VatCalculator` | `app/Domain/Shared/Tax/VatCalculator.php` | KDV ayırma/ekleme |
| Roller | `app/Support/Auth/{Roles,Permissions}.php` | Yetkilerin tek kaynağı |
| Site genişletme | `app/Providers/SiteServiceProvider.php` | `sites/{code}/bootstrap.php`, `lang/` |

## Katalog (Faz 4)

| Bileşen | Yer | Not |
|---|---|---|
| Modeller | `app/Domain/Catalog/Models` | Category (nested set), Brand, Attribute(+Value), Product, ProductVariant, StockMovement, VariantPriceHistory, Badge, ProductReview |
| Stok | `RecordStockMovementAction` | Tek yazma yolu; satır kilidi; olaylar: StockLow, StockDepleted, ProductBackInStock |
| Fiyat | `UpdateVariantPricingAction`, `VariantPrice` | Geçmiş kaydı; efektif fiyat (indirim tarihleri), KDV |
| Ürün | `SaveProductAction`, `GenerateVariantsAction`, `PublishProductAction` | Varsayılan varyant, kombinasyon üretimi, yayın kontrolü |
| Türetilmiş alanlar | `RefreshProductAggregatesAction` | min/max fiyat, stokta mı, arama metni, puan |
| Para alanı | `MoneyCast`, `App\Filament\Forms\MoneyInput` | Kuruş ↔ Money; "1.299,90" girişi |
| Yetki | `CatalogPolicy` | `manage catalog` (Süper Admin, Yönetici, Editör) |

## Tema ve eklenti katmanı (Faz 21–22)

```
Çekirdek (app/)  ──kancalar (Hooks), olaylar, bloklar, kısa kodlar──▶  Tema (themes/, storage/app/themes)
       │                                                               yalnızca sunum; theme.php → ThemeContext (K-085)
       └──AbstractPlugin (ServiceProvider)──────────────────────────▶  Eklenti (plugins/, storage/app/plugins)
                                                                       iş mantığı + plg_ tabloları + panel (K-092)
```

- Yükleme sırası (her istek): çekirdek sağlayıcılar kaydolur → `booting`: etkin eklentiler (bağımlılıklar önce) kaydolur → tüm sağlayıcılar boot olur → mağaza isteğinde `ApplyTheme` temayı ve `theme.php`'yi uygular.
- Blok kaynakları: `resources/blocks` → etkin eklentilerin `blocks/` → tema zinciri (sonraki ezer).
- Görünüm ad alanları: `theme::` (zincir), `plugin-{slug}::` (eklenti).
- Ayrıntı: [THEMES.md](THEMES.md), [HOOKS.md](HOOKS.md), [PLUGINS.md](PLUGINS.md).

## Temel ilkeler

1. **Para her zaman integer (kuruş)** saklanır; `Money` value object ile hesaplanır. Float kullanılmaz.
2. **İş mantığı Action sınıflarında** — Controller, Livewire ve Filament aynı Action'ı çağırır.
3. **Sipariş anındaki veriler kopyalanır** (ürün adı, fiyat, KDV, adres, sözleşme metni) — ürün sonradan değişse de sipariş değişmez.
4. **Ödeme/stok işlemleri transaction + satır kilidi** ile yapılır; ödeme callback'leri idempotent.
5. **Temalar yalnızca sunum katmanıdır** — iş mantığı içermez, çekirdek veriyi view-model'ler üzerinden alır.
6. **Genişletme noktaları**: olaylar (events), driver arayüzleri, tema bölümleri. Çekirdek dosyalar siteye özel değiştirilmez.
7. **Sipariş durumu yalnızca durum makinesiyle değişir**: `OrderStatus::transitions()` hangi aktörün (müşteri, yönetici, sistem, ödeme sağlayıcı) hangi geçişi yapabileceğini tanımlar; tek giriş `TransitionOrderStatusAction` (kilit + geçmiş + `OrderStatusChanged` olayı). İptal, kargo, teslim ve iade Action'ları bunun üzerine kurulur.
8. **İki ayrı kimlik alanı**: personel `web` guard + `users` (Filament), müşteri `customer` guard + `customers` (Fortify, tema ekranları). Müşteri verisine erişim her zaman `$customer->addresses()`/`orders()` ilişkisi üzerinden.
9. **İndirimler tek motordan**: `PromotionEngine` saf (DB/zaman yok), `CartPricer` tek fiyatlandırma noktası olarak onu çağırır; yan etkiler (kullanım sayacı) yalnızca `PlaceOrderAction` transaction'ında.
10. **Bildirimler olaylardan**: iş akışı olay yayar, `NotificationServiceProvider` olay → bildirim eşlemesini yapar; tüm bildirimler kuyrukta ve `afterCommit`. SMS `SmsProvider` sürücüleriyle (Netgsm, log).
11. **Yasal kayıtlar değişmez**: yayınlanan yasal metin sürümleri, sipariş sözleşme kopyaları ve rıza kayıtları yalnızca eklenir (model düzeyinde kilit); periyodik imha bunlara dokunmaz.
12. **Site başına kurulum**: `store:install` / `store:update` / `store:doctor`; önbellek, Redis, oturum ve Horizon önekleri `STORE_CODE`'dan (docs/DEPLOY.md).

## Veri modeli (özet)

```
categories ─┬─< category_product >─┬─ products ─< product_variants ─< variant_option_values
            │                       │      │
brands ─────┘                       │      ├─< product_attribute_values
                                    │      └─< reviews
customers ─< addresses              │
customers ─< carts ─< cart_items >──┘
customers ─< orders ─< order_items
                  ├─< order_status_histories
                  ├─< payments ─< payment_transactions
                  └─< shipments
coupons ─< coupon_usages
settings, themes_settings, pages, posts, menus, menu_items, banners, redirects
```

Ayrıntılı şema Faz 4 başında bu dosyaya eklenecek.
