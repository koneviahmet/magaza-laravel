# Faz 6 — Sepet ve Checkout: Uygulama Planı

> Üst plan: [PLAN.md](../PLAN.md) → Faz 6 · Mimari: [ARCHITECTURE.md](../ARCHITECTURE.md) · Güvenlik: [SECURITY.md](../SECURITY.md)
> Sonraki fazlar: [faz-07-odeme.md](faz-07-odeme.md) · [faz-08-siparis.md](faz-08-siparis.md)
> Durum işaretleri PLAN.md ile aynıdır: `[ ]` yapılmadı · `[x]` tamamlandı · `[~]` devam ediyor · `[-]` iptal/ertelendi

---

## 1. Amaç ve kapsam

Müşterinin ürünü sepete eklemesinden **siparişin oluşturulup ödeme adımına devredilmesine** kadar olan akış:

- Sepet servisi: misafir ve üye sepeti, girişte birleştirme, stok/fiyat yeniden doğrulama.
- Adım adım checkout: **adres → kargo → ödeme yöntemi → onay** (tek sayfa varyantı temada).
- Türkiye il/ilçe(/mahalle) veri seti; bireysel/kurumsal fatura adresi.
- Kargo yöntemleri ve ücret hesaplayıcıları (sabit, X TL üzeri ücretsiz, desi/ağırlık, bölge).
- Sipariş notu, hediye paketi.
- **Siparişin oluşturulması** (`PlaceOrderAction`): fiyat yeniden hesaplama, stok rezervasyonu, sipariş no, ürün/fiyat/KDV/adres/sözleşme snapshot'ı.
- Ön bilgilendirme formu ve mesafeli satış sözleşmesinin sipariş anında **render edilmiş hâliyle** kaydı.
- Terk edilmiş sepet kaydı (hatırlatma e-postası Faz 12'de).

**Kapsam dışı:** Ödeme sağlayıcı çağrıları (Faz 7), sipariş durum yönetimi ekranları/kargo takibi/iade (Faz 8), kupon ve kampanya motoru (Faz 10 — ancak sepet fiyatlayıcısında indirim için genişletme noktası bırakılır), yasal metinlerin içerik yönetimi (Faz 13 — bu fazda sürümlü basit şablon altyapısı kurulur).

### Önkoşullar / bağımlılıklar

| Bağımlılık | Faz | Bu fazın beklediği |
|---|---|---|
| `products`, `product_variants` (fiyat, KDV oranı, stok, ağırlık, desi) | 4 | Her satılabilir birim bir varyanttır (varyantsız ürün = tek varyant). `track_stock`, `stock_quantity`, `allow_backorder`, `vat_rate`, `weight_grams`, `desi` kolonları. |
| `stock_movements` | 4 | Stok düşüm/iade hareketi kaydı. |
| Tema view'ları, `ThemeManager` | 5 | Sepet/checkout Blade şablonları temada; mantık `app/Livewire`'da. |
| Müşteri kimliği | 9 | **Karar (K-012):** müşteriler ayrı `customers` tablosunda, `customer` guard ile. Tüm müşteri FK'leri `customer_id → customers`. Model Faz 6 başında en az haliyle oluşturulur, Faz 9 genişletir. |

> Faz 8'in **durum makinesi çekirdeği** (`OrderStatus` enum + `TransitionOrderStatusAction`) bu fazda oluşturulur, çünkü `PlaceOrderAction` ve Faz 7 callback'leri buna ihtiyaç duyar. Admin ekranları ve yan etkiler Faz 8'de.

---

## 2. Önerilen kararlar (DECISIONS.md'ye eklenecek)

| No | Karar | Gerekçe |
|---|---|---|
| K-0xx | **Misafir sepeti de veritabanında** tutulur; tarayıcıda yalnızca şifreli çerezde rastgele `cart token` (UUID değil, 40 karakter rastgele) bulunur. | Terk edilmiş sepet kaydı, cihazlar arası tutarlılık ve oturum süresinden bağımsızlık. PLAN.md'deki "misafir: oturum" ifadesi bununla güncellenir. |
| K-0xx | Stok, **sipariş oluşturulurken** (ödeme öncesi) atomik düşülür ve süreli **rezervasyon** kaydı açılır; ödeme gelmezse süre sonunda iade edilir. | Ödeme sayfasındayken stokun başkasına satılmasını önler; overselling yok. Sepete eklemek stok ayırmaz. |
| K-0xx | Sipariş numarası **yıllık sayaç tablosu** ile üretilir: `{prefix}-{YYYY}-{NNNNNN}`. | Okunabilir, sıralı, sitelere göre önekli; `AUTO_INCREMENT`e bağlı değil. |
| K-0xx | Checkout durumu `checkout_sessions` tablosunda tutulur (Livewire state'i yalnızca UI içindir). | Sayfa yenileme, adım geri dönme, idempotent sipariş oluşturma (`checkout_sessions.id` = idempotency anahtarı). |
| K-0xx | Para kolonları `unsignedBigInteger` (kuruş); hesap tamamen `Money`/`VatCalculator` ile. | K-006. |

---

## 3. Veri modeli

Tüm tablolarda `id` bigint, `timestamps`. Para kolonları `unsignedBigInteger` kuruş (iade/indirim gibi işaretli olabilecekler açıkça belirtilmiştir). `currency` `char(3)`.

### 3.1 Konum veri seti

**`provinces`** — 81 il
| Kolon | Tip | Not |
|---|---|---|
| id | unsignedTinyInteger PK | **Plaka kodu** (1–81), auto-increment değil |
| name | string(64) | "İstanbul" |
| slug | string(64) unique | |
| region | string(32) nullable | Coğrafi bölge (bölge bazlı kargo için) |

**`districts`** — ilçeler (~973)
| Kolon | Tip | Not |
|---|---|---|
| id | unsignedSmallInteger PK | Veri setinin kendi kimliği |
| province_id | FK → provinces, restrict | index |
| name | string(64) | |
| | | unique(province_id, name) |

**`neighbourhoods`** — mahalleler (on binlerce kayıt; **isteğe bağlı**, ayar ile kapatılabilir)
| Kolon | Tip | Not |
|---|---|---|
| id | unsignedInteger PK | |
| district_id | FK → districts, restrict | index |
| name | string(128) | |
| postal_code | char(5) nullable | |

- Veri kaynağı `database/data/tr/{provinces,districts,neighbourhoods}.json`; `TurkeyLocationSeeder` toplu `insert` ile yükler (chunk 1000). Kaynak ve lisans **Açık sorular**'da.
- Adres formunda mahalle seçimi ayarla (`checkout.neighbourhood_mode`: `select` | `free_text` | `off`) yönetilir; mahalle verisi eksik/eski olabileceğinden varsayılan `free_text` + öneri listesi.
- Okuma: `LocationRepository` uzun süreli önbellek (`rememberForever`, etiket `locations`).

### 3.2 Müşteri adres defteri (Faz 9 ile paylaşılır, şema burada)

**`addresses`**
| Kolon | Tip | Not |
|---|---|---|
| customer_id | FK → customers, cascadeOnDelete | index |
| title | string(50) | "Ev", "İş" |
| first_name, last_name | string(80) | |
| phone | string(20) | E.164 normalize (`+905xxxxxxxxx`) |
| province_id | FK → provinces | |
| district_id | FK → districts | |
| neighbourhood_id | FK nullable → neighbourhoods, nullOnDelete | |
| neighbourhood_name | string(128) nullable | Serbest metin seçeneği |
| address_line | string(500) | |
| postal_code | char(5) nullable | |
| billing_type | enum string(16) | `individual` \| `corporate` |
| identity_number | text nullable, **encrypted cast** | TCKN (isteğe bağlı, bkz. Açık sorular) |
| company_name | string(200) nullable | kurumsal |
| tax_number | string(11) nullable | VKN 10 hane (şahıs şirketi için TCKN 11) |
| tax_office | string(100) nullable | |
| is_e_invoice_payer | boolean default false | e-Fatura mükellefi (Faz 8 fatura entegrasyonu için) |
| is_default_shipping, is_default_billing | boolean | |

### 3.3 Sepet

**`carts`**
| Kolon | Tip | Not |
|---|---|---|
| token_hash | char(64) unique | Çerezdeki token'ın SHA-256'sı (DB sızıntısında çerez taklit edilemez) |
| customer_id | FK nullable → customers, nullOnDelete | index |
| status | string(16) | `CartStatus`: `active`, `merged`, `converted`, `abandoned` · index(status, last_activity_at) |
| currency | char(3) | Sepet açıldığındaki mağaza para birimi |
| email | string nullable | Checkout'ta girilince (terk edilmiş sepet için) |
| marketing_consent | boolean default false | Hatırlatma e-postası için açık rıza (İYS — Faz 13) |
| coupon_code | string(64) nullable | Faz 10 genişletme noktası |
| last_activity_at | timestamp | |
| abandoned_at | timestamp nullable | |
| converted_order_id | FK nullable → orders, nullOnDelete | |
| | | index(customer_id, status) — müşterinin tek `active` sepeti uygulama katmanında garanti (kilitle) |

**`cart_items`**
| Kolon | Tip | Not |
|---|---|---|
| cart_id | FK → carts, cascadeOnDelete | |
| product_variant_id | FK → product_variants, cascadeOnDelete | |
| quantity | unsignedSmallInteger | 1…`max_per_line` (ayar, varsayılan 20) |
| unit_price_seen | unsignedBigInteger | Kullanıcının **gördüğü** son birim fiyat — yalnızca "fiyat değişti" uyarısı için; **hesapta kullanılmaz** |
| | | unique(cart_id, product_variant_id) |

> Sepette fiyat saklanmaz; toplamlar her istekte `CartPricer` ile güncel katalogdan hesaplanır.

### 3.4 Checkout oturumu

**`checkout_sessions`**
| Kolon | Tip | Not |
|---|---|---|
| id | ulid PK | **Idempotency anahtarı** |
| cart_id | FK → carts, cascadeOnDelete | index |
| customer_id | FK nullable → customers | |
| email | string | |
| phone | string(20) | |
| shipping_address | json | `AddressData` serileştirilmiş |
| billing_address | json nullable | null ⇒ teslimatla aynı |
| shipping_method_id | FK nullable → shipping_methods | |
| payment_method | string(32) nullable | `PaymentMethod` enum (Faz 7) |
| gift_wrap | boolean default false | |
| gift_message | string(300) nullable | |
| customer_note | string(500) nullable | |
| quote_hash | char(64) nullable | Onay adımında gösterilen toplamların hash'i (bkz. 6.1) |
| step | string(16) | `address`, `shipping`, `payment`, `review` |
| order_id | FK nullable unique → orders | Sipariş oluşunca dolar (çift sipariş önleme) |
| expires_at | timestamp | 2 saat hareketsizlikte geçersiz |

### 3.5 Kargo yöntemleri

**`shipping_methods`**
| Kolon | Tip | Not |
|---|---|---|
| name | json (translatable) | "Standart Kargo" |
| description | json nullable | |
| carrier | string(32) nullable | `yurtici`, `aras`, `mng`, `surat`, `hepsijet` (Faz 8 entegrasyonu için) |
| calculator | string(32) | `ShippingCalculatorType`: `flat`, `weight`, `desi`, `region` |
| config | json | Hesaplayıcıya özel (aşağıda) |
| free_over_amount | unsignedBigInteger nullable | X TL üzeri ücretsiz (indirim sonrası ara toplam, KDV dahil) |
| vat_rate | unsignedTinyInteger default 20 | Kargo hizmeti KDV'si (bkz. Açık sorular) |
| allowed_province_ids | json nullable | null ⇒ tüm iller |
| min_order_amount, max_order_amount | unsignedBigInteger nullable | |
| supports_cod | boolean default true | Kapıda ödeme ile birlikte kullanılabilir mi (Faz 7) |
| estimated_days_min, estimated_days_max | unsignedTinyInteger nullable | |
| is_active | boolean | |
| sort_order | unsignedSmallInteger | |

`config` örnekleri:
- `flat`: `{"amount": 4990}`
- `weight`: `{"brackets": [{"max_grams": 1000, "amount": 4990}, {"max_grams": 5000, "amount": 7990}], "per_extra_kg": 1000}`
- `desi`: `{"divisor": 3000, "brackets": [{"max_desi": 3, "amount": 4990}, ...], "per_extra_desi": 800}` — sepet desisi = Σ max(varyant desisi, ağırlık kg) × adet (kargo firmalarının "büyük olan" kuralı; firma kuralı **doğrulanacak**)
- `region`: `{"default": 5990, "regions": {"Doğu Anadolu": 7990}, "provinces": {"34": 3990}}`

Config, model kaydedilirken hesaplayıcının `rules()` metoduyla doğrulanır (Filament formunda da aynı kurallar).

### 3.6 Sipariş (snapshot) tabloları — bu fazda oluşturulur

**`orders`**
| Kolon | Tip | Not |
|---|---|---|
| number | string(32) unique | `TSB-2026-000123` |
| customer_id | FK nullable → customers, nullOnDelete | index |
| checkout_session_id | ulid unique | İkinci savunma hattı: aynı checkout'tan ikinci sipariş DB'de reddedilir |
| access_token_hash | char(64) | Misafirin sipariş sayfasına erişimi (imzalı link) |
| status | string(24) | `OrderStatus` (Faz 8 doc) · index(status, created_at) |
| payment_status | string(24) | `PaymentStatus` (Faz 7) · index |
| payment_method | string(32) | |
| currency | char(3) | |
| subtotal | unsignedBigInteger | Satırların KDV dahil toplamı (indirim öncesi) |
| discount_total | unsignedBigInteger default 0 | |
| shipping_total | unsignedBigInteger | KDV dahil |
| payment_fee_total | unsignedBigInteger default 0 | Kapıda ödeme ek ücreti vb. |
| gift_wrap_total | unsignedBigInteger default 0 | |
| vat_total | unsignedBigInteger | |
| grand_total | unsignedBigInteger | Müşteriden alınacak tutar (taksit vade farkı hariç — farkı `payments` tutar) |
| vat_breakdown | json | `[{"rate":20,"base":..., "vat":...}]` fatura için |
| prices_include_vat | boolean | Sipariş anındaki ayar |
| email, phone | string | İletişim snapshot'ı |
| customer_name | string(160) | Arama için denormalize |
| customer_note | string(500) nullable | |
| gift_wrap | boolean, gift_message string(300) nullable | |
| shipping_method_id | FK nullable → shipping_methods, nullOnDelete | |
| shipping_method_snapshot | json | Ad, taşıyıcı, hesaplayıcı, config, tahmini süre |
| locale | string(8) | Bildirimler için |
| ip_address | string(45) | Sözleşme kabulü ve dolandırıcılık incelemesi (KVKK: saklama süresi Faz 13) |
| user_agent | string(512) | |
| reserved_until | timestamp nullable | Ödeme bekleyen siparişin stok rezervasyon bitişi · index |
| placed_at | timestamp | |
| paid_at, cancelled_at | timestamp nullable | |
| | | index(customer_id, created_at), index(email) |

**`order_items`**
| Kolon | Tip | Not |
|---|---|---|
| order_id | FK → orders, cascadeOnDelete | |
| product_id | FK nullable → products, nullOnDelete | Ürün silinse de satır kalır |
| product_variant_id | FK nullable → product_variants, nullOnDelete | |
| sku | string(64) | snapshot |
| name | string(255) | Sipariş dilinde ürün adı snapshot |
| variant_label | string(255) nullable | "Kehribar / 33'lük" |
| options | json nullable | `{"Malzeme":"Kehribar","Boncuk":"33"}` |
| image_url | string nullable | Snapshot anındaki küçük görsel yolu (Faz 8: kopyalanmış dosya önerilir) |
| quantity | unsignedSmallInteger | |
| unit_price | unsignedBigInteger | KDV dahil birim fiyat (indirim öncesi) |
| unit_list_price | unsignedBigInteger nullable | Üstü çizili liste fiyatı (gösterim) |
| discount_amount | unsignedBigInteger default 0 | Satıra dağıtılmış indirim (`Money::allocate`) |
| line_total | unsignedBigInteger | unit_price × qty − discount |
| vat_rate | unsignedTinyInteger | |
| vat_amount | unsignedBigInteger | `VatCalculator::vatFromGross(line_total, rate)` |
| weight_grams, desi | unsignedInteger nullable | Kargo/irsaliye |
| refunded_quantity | unsignedSmallInteger default 0 | Faz 8 iade |

**`order_addresses`**
| Kolon | Tip | Not |
|---|---|---|
| order_id | FK → orders, cascadeOnDelete | |
| type | string(16) | `shipping` \| `billing` · unique(order_id, type) |
| first_name, last_name, phone | | |
| province_id, district_id | unsignedTinyInteger/SmallInteger, **FK yok** | Kaynak veri değişse de snapshot bozulmasın |
| province_name, district_name, neighbourhood_name | string | **Metin snapshot** |
| address_line, postal_code | | |
| billing_type | string(16) nullable | yalnızca billing |
| identity_number | text nullable encrypted | |
| company_name, tax_number, tax_office | nullable | |
| is_e_invoice_payer | boolean default false | |

**`order_agreements`** — ön bilgilendirme formu ve mesafeli satış sözleşmesi
| Kolon | Tip | Not |
|---|---|---|
| order_id | FK → orders, **restrictOnDelete** | Sözleşmesi olan sipariş silinemez |
| type | string(32) | `preliminary_information`, `distance_sales`, (ileride `kvkk_notice`) · unique(order_id, type) |
| legal_document_version_id | FK nullable → legal_document_versions | Kullanılan şablon sürümü |
| title | string | |
| content_html | longText | **Siparişe göre render edilmiş tam metin** (satıcı bilgileri, ürünler, toplamlar, adres, cayma hakkı) |
| content_hash | char(64) | SHA-256(content_html) — sonradan değiştirilmediğinin kanıtı |
| accepted_at | timestamp | |
| ip_address, user_agent | | |

**`legal_document_versions`** (Faz 13 içerik yönetimini genişletir; bu fazda seed'lenen taslak şablonlar)
| Kolon | Tip | Not |
|---|---|---|
| type | string(32) | |
| locale | string(8) | |
| version | unsignedInteger | unique(type, locale, version) |
| body_template | longText | Blade-dışı güvenli yer tutucu şablonu (`{{seller.name}}`, `{{order.items_table}}` …) — kullanıcı girdisi kod olarak çalıştırılmaz |
| published_at | timestamp nullable | En yeni yayınlanmış sürüm kullanılır |

**`order_number_sequences`**
| Kolon | Tip | Not |
|---|---|---|
| prefix | string(16) | |
| year | unsignedSmallInteger | |
| last_value | unsignedInteger | |
| | | PK/unique(prefix, year) |

**`order_status_histories`** (şema burada, kullanım Faz 8)
| Kolon | Tip | Not |
|---|---|---|
| order_id | FK → orders, cascadeOnDelete | index(order_id, created_at) |
| from_status | string(24) nullable | |
| to_status | string(24) | |
| actor_type | string(16) | `customer`, `admin`, `system`, `gateway` |
| actor_id | unsignedBigInteger nullable | |
| reason | string(500) nullable | |
| meta | json nullable | |

**`stock_reservations`**
| Kolon | Tip | Not |
|---|---|---|
| order_id | FK → orders, cascadeOnDelete | |
| product_variant_id | FK → product_variants | |
| quantity | unsignedSmallInteger | |
| status | string(16) | `active`, `committed` (ödendi), `released` (iade edildi) · index(status, expires_at) |
| expires_at | timestamp | |
| | | unique(order_id, product_variant_id) |

> Stok `product_variants.stock_quantity` üzerinden **rezervasyon anında düşülür**; `stock_reservations` iade edilecek miktarın ve sürenin kaydıdır. Böylece "mevcut stok" sorgusu tek kolondur ve hızlıdır. Her düşüm/iade `stock_movements`'a (Faz 4) `reason = order_reserved | order_released | order_cancelled` ile yazılır.

### 3.7 Ayarlar (`spatie/laravel-settings`)

`app/Settings/CheckoutSettings.php` (grup `checkout`) — `database/settings/` altında yeni migration:

| Alan | Varsayılan | Not |
|---|---|---|
| `step_mode` | `multi_step` | `multi_step` \| `single_page` (tema hangisini destekliyorsa) |
| `require_phone` | true | |
| `collect_identity_number` | `optional` | `off` \| `optional` \| `required` (bkz. Açık sorular) |
| `neighbourhood_mode` | `free_text` | |
| `gift_wrap_enabled` / `gift_wrap_fee` | false / 0 | kuruş |
| `gift_wrap_vat_rate` | 20 | |
| `order_note_enabled` | true | |
| `max_quantity_per_line` | 20 | |
| `max_lines_per_cart` | 50 | |
| `reservation_minutes_card` | 30 | Kartlı ödemede rezervasyon süresi |
| `reservation_hours_bank_transfer` | 48 | Havale için (Faz 7) |
| `abandoned_after_minutes` | 120 | |
| `min_order_amount` | 0 | |

`CommerceSettings.guest_checkout` mevcut — misafir checkout'u buradan açılır/kapanır.

---

## 4. Dosya listesi

### 4.1 Domain — `app/Domain/Cart`
```
Models/Cart.php, Models/CartItem.php
Enums/CartStatus.php
Data/CartLineData.php            # varyant, adet, birim fiyat (Money), KDV oranı, uyarılar
Data/CartTotals.php              # subtotal, discount, shipping, paymentFee, giftWrap, vat, grand, vatBreakdown
Data/CartIssue.php               # PriceChanged, OutOfStock, QuantityReduced, ProductUnavailable
Services/CartResolver.php        # istekten aktif sepeti bulur/oluşturur (çerez token / customer guard)
Services/CartPricer.php          # TEK fiyatlandırma noktası (görüntüleme + sipariş)
Contracts/CartAdjustment.php     # Faz 10 indirim kuralları için genişletme noktası
Actions/AddToCartAction.php
Actions/UpdateCartItemQuantityAction.php
Actions/RemoveCartItemAction.php
Actions/ClearCartAction.php
Actions/MergeGuestCartAction.php # giriş olayında
Actions/ValidateCartAction.php   # stok/fiyat/yayın durumu kontrolü → list<CartIssue>
Actions/MarkAbandonedCartsAction.php
Events/CartItemAdded.php, Events/CartMerged.php, Events/CartAbandoned.php
Listeners/MergeCartOnLogin.php   # Illuminate\Auth\Events\Login
Exceptions/CartLimitExceeded.php, Exceptions/InsufficientStock.php
```

### 4.2 Domain — `app/Domain/Checkout`
```
Models/CheckoutSession.php
Enums/CheckoutStep.php
Data/AddressData.php             # readonly DTO + fromArray/toArray
Data/BillingData.php
Data/CheckoutQuote.php           # CartTotals + seçilen kargo/ödeme; hash() üretir
Actions/StartCheckoutAction.php
Actions/SaveCheckoutAddressAction.php
Actions/SelectShippingMethodAction.php
Actions/SelectPaymentMethodAction.php
Actions/BuildCheckoutQuoteAction.php
Actions/PlaceOrderAction.php     # çekirdek (bkz. §5)
Support/AddressRules.php         # Livewire Form + FormRequest'in ortak kuralları
Rules/TurkishIdentityNumber.php  # TCKN algoritma kontrolü
Rules/TurkishTaxNumber.php       # VKN 10 hane algoritma kontrolü
Rules/TurkishPhone.php
Rules/DistrictBelongsToProvince.php
Exceptions/CheckoutExpired.php, Exceptions/QuoteChanged.php, Exceptions/CartNotCheckoutable.php
```

### 4.3 Domain — `app/Domain/Shipping`
```
Models/ShippingMethod.php
Enums/ShippingCalculatorType.php
Contracts/ShippingCalculator.php      # calculate(ShippingContext, array $config): ?Money ; rules(): array
Data/ShippingContext.php              # subtotal(Money), toplam gram, toplam desi, province_id, satır sayısı
Data/ShippingOption.php               # method, price(Money), isFree, eta
Calculators/FlatRateCalculator.php
Calculators/WeightBasedCalculator.php
Calculators/DesiBasedCalculator.php
Calculators/RegionBasedCalculator.php
Services/ShippingCalculatorRegistry.php  # enum → sınıf; config/shipping.php ile siteye özel ekleme
Actions/ListAvailableShippingOptionsAction.php  # aktiflik, il kısıtı, min/max, free_over uygular
```
`free_over_amount` her hesaplayıcının üstünde ortak bir dekoratör gibi `ListAvailableShippingOptionsAction` içinde uygulanır (tek yerde).

### 4.4 Domain — `app/Domain/Order` (bu fazda oluşturulanlar)
```
Models/Order.php, OrderItem.php, OrderAddress.php, OrderAgreement.php, OrderStatusHistory.php,
       OrderNumberSequence.php, StockReservation.php
Enums/OrderStatus.php               # tam liste ve geçiş tablosu Faz 8 dokümanında
Enums/AddressType.php, BillingType.php, AgreementType.php, ReservationStatus.php
Actions/GenerateOrderNumberAction.php
Actions/ReserveStockAction.php
Actions/ReleaseStockReservationAction.php
Actions/CommitStockReservationAction.php   # Faz 7 ödeme başarılı
Actions/TransitionOrderStatusAction.php    # çekirdek; Faz 8 genişletir
Actions/RenderOrderAgreementsAction.php
Jobs/ReleaseExpiredReservationsJob.php     # scheduler: her dakika
Events/OrderPlaced.php
Policies/OrderPolicy.php                   # view: sahibi veya geçerli misafir token'ı
```

### 4.5 Domain — `app/Domain/Shared` / `app/Domain/Customer`
```
Shared/Models/Province.php, District.php, Neighbourhood.php
Shared/Services/LocationRepository.php
Customer/Models/Address.php
Customer/Policies/AddressPolicy.php
```

### 4.6 HTTP, Livewire, rotalar
```
app/Livewire/Cart/CartPage.php
app/Livewire/Cart/CartDrawer.php
app/Livewire/Cart/AddToCartButton.php
app/Livewire/Checkout/CheckoutWizard.php       # adım yönetimi
app/Livewire/Checkout/Steps/AddressStep.php
app/Livewire/Checkout/Steps/ShippingStep.php
app/Livewire/Checkout/Steps/PaymentStep.php    # yöntem seçimi; sağlayıcı formu Faz 7
app/Livewire/Checkout/Steps/ReviewStep.php     # sözleşmeler + onay
app/Livewire/Checkout/Forms/AddressForm.php    # Livewire Form; kurallar AddressRules'tan
app/Livewire/Location/ProvinceDistrictSelect.php
app/Http/Controllers/Checkout/AgreementPreviewController.php  # sözleşme önizleme (modal içeriği)
app/Http/Controllers/Order/OrderConfirmationController.php    # "siparişiniz alındı" / ödeme yönlendirme
app/Http/Requests/Cart/AddToCartRequest.php    # Livewire dışı (JS'siz) form için
app/Http/Requests/Checkout/PlaceOrderRequest.php
app/Http/Middleware/EnsureCartCookie.php
app/Filament/Resources/ShippingMethodResource.php
app/Filament/Pages/CheckoutSettingsPage.php
app/Settings/CheckoutSettings.php
config/shipping.php
database/data/tr/*.json, database/seeders/TurkeyLocationSeeder.php
themes/sade/views/cart/*.blade.php, themes/sade/views/checkout/*.blade.php
```

> **FormRequest ↔ Livewire:** Livewire bileşenleri FormRequest kullanamadığından doğrulama kuralları `AddressRules`, `CheckoutRules` gibi tek kaynaklı sınıflarda tutulur; Livewire Form nesneleri ve (JS'siz/geri dönüş) FormRequest'ler aynı kuralları çağırır. CLAUDE.md kuralının bu yorumu DECISIONS.md'ye yazılır.

Rotalar (Türkçe URL, İngilizce rota adı): `/sepet` (`cart.show`), `/odeme` (`checkout.show`), `/odeme/sozlesme/{type}` (`checkout.agreement`), `/siparis/{number}/tamamlandi` (`orders.confirmation`, imzalı URL).

---

## 5. Temel akışlar

### 5.1 Sepet fiyatlandırma (`CartPricer`)
1. Satırların varyantlarını tek sorguda yükle (`with('product')`), yayında olmayanları/silinenleri `ProductUnavailable` sorunu olarak ayır.
2. Her satır: güncel satış fiyatı (indirim tarih aralığı dahil, Faz 4'ün `PriceResolver`'ı) → `Money` × adet.
3. Faz 10 `CartAdjustment`'ları (şimdilik boş liste) → indirim toplamı; satırlara `Money::allocate` ile oransal dağıt.
4. KDV: `prices_include_vat` ise satır brütünden `VatCalculator::vatFromGross`; değilse `grossFromNet` ile brüte çevir. KDV **satır bazında** hesaplanıp oranlara göre toplanır (`vat_breakdown`).
5. Kargo, ödeme ek ücreti, hediye paketi kendi KDV oranlarıyla eklenir.
6. Çıktı `CartTotals` — görüntüleme ve `PlaceOrderAction` **aynı** sınıfı kullanır.

### 5.2 Sepet birleştirme (giriş)
`Login` olayında `MergeGuestCartAction`: misafir sepeti ve kullanıcının aktif sepeti `lockForUpdate`; aynı varyantlar için adet = max(a, b) değil **toplam** (stok ve `max_quantity_per_line` ile sınırlanır), misafir sepeti `merged`, çerez kullanıcının sepet token'ına güncellenir. Oturum yenilemesi (`session()->regenerate()`) Fortify tarafında zaten yapılır.

### 5.3 Checkout adımları
| Adım | Yapılan | Sunucu doğrulaması |
|---|---|---|
| Başlat | `StartCheckoutAction`: sepet boş değil, `ValidateCartAction` temiz, misafir izni, min. tutar | Sorun varsa sepete geri döner |
| Adres | E-posta, telefon, teslimat adresi; "fatura adresi farklı" → bireysel/kurumsal | İl–ilçe tutarlılığı, TCKN/VKN algoritması, kurumsal ise firma adı + VKN + vergi dairesi zorunlu |
| Kargo | `ListAvailableShippingOptionsAction` teslimat iline göre | Seçilen yöntem hâlâ listede mi |
| Ödeme | Aktif yöntemler (Faz 7 `PaymentMethodRegistry`); kapıda ödeme, kargo `supports_cod` değilse gizli | |
| Onay | Özet + ön bilgilendirme formu + mesafeli satış sözleşmesi (render edilmiş önizleme) + iki ayrı onay kutusu; `quote_hash` saklanır | Kutular işaretli değilse sipariş yok |

### 5.4 `PlaceOrderAction` — sıra ve kilitler
```
Girdi: CheckoutSession id, istek bağlamı (ip, user agent, locale)

0. Rate limit + checkout_sessions.order_id dolu ise → mevcut siparişi döndür (idempotent).
1. DB::transaction(attempts: 3):
   a. checkout_sessions satırı lockForUpdate; order_id doluysa → döndür.
   b. carts satırı lockForUpdate; status active değilse → CartNotCheckoutable.
   c. CartPricer ile YENİDEN fiyatla → yeni quote_hash; onay adımındaki hash ile farklıysa
      → QuoteChanged (müşteriye yeni toplam gösterilir, tekrar onay istenir).
   d. ReserveStockAction: varyant id'leri ARTAN sırada lockForUpdate (deadlock önleme);
      track_stock olanlar için `stock_quantity >= qty` kontrolü, düşüm, stock_movements,
      stock_reservations(expires_at).
      Yetersizse → InsufficientStock (tüm transaction geri alınır).
   e. GenerateOrderNumberAction (sayaç satırı lockForUpdate — kilit EN SON alınır ki kısa sürsün).
   f. orders + order_items + order_addresses insert (snapshot).
   g. RenderOrderAgreementsAction → order_agreements (content_html + hash + kabul bilgisi).
   h. order_status_histories: null → pending_payment (veya COD için Faz 7 kuralı).
   i. checkout_sessions.order_id, carts.status = converted, converted_order_id.
2. Commit sonrası (afterCommit): OrderPlaced olayı (bildirimler Faz 12, kuyrukta).
3. Faz 7: ödeme yöntemine göre InitiatePaymentAction (HTTP çağrısı transaction DIŞINDA).
```
- Sipariş durumu ödeme yöntemi seçimine göre başlar: kart/havale → `pending_payment`; kapıda ödeme → Faz 7 belgesindeki kural.
- Transaction içinde **dış HTTP çağrısı yapılmaz**.
- `PlaceOrderAction` Livewire, (ileride) API ve testler tarafından aynı şekilde çağrılır.

### 5.5 Sipariş numarası
`GenerateOrderNumberAction`: `order_number_sequences` (prefix=`store()->orderPrefix()`, year=`now('Europe/Istanbul')->year`) satırını `lockForUpdate` ile al; yoksa `insertOrIgnore` sonra tekrar kilitle; `last_value + 1`; biçim `sprintf('%s-%d-%06d', $prefix, $year, $n)` → `TSB-2026-000123`. 999 999'u aşarsa basamak genişler (uniq kalır). Önek yalnızca `[A-Z0-9]{2,8}` kabul eder (config doğrulaması `StoreServiceProvider`'da). Ödeme sağlayıcılarına giden referans (ör. tire kabul etmeyebilen alanlar) Faz 7'de ayrı üretilir.

### 5.6 Rezervasyon süresi dolması
`ReleaseExpiredReservationsJob` her dakika: `stock_reservations.status = active AND expires_at < now()` olan siparişleri tek tek (sipariş satırı `lockForUpdate`, ardından varyantlar artan sırada) işler: ödeme durumu hâlâ ödenmemişse stok iadesi + sipariş `cancelled` (sebep `payment_timeout`). Geç gelen ödeme callback'i Faz 7 §6.5'te ele alınır. `withoutOverlapping()` + `onOneServer()`.

### 5.7 Sözleşme snapshot'ı
`RenderOrderAgreementsAction`: en son yayınlanmış `legal_document_versions` şablonunu alır; yer tutucuları güvenli bir değiştiriciyle doldurur (tüm değerler `e()` ile kaçırılır; ürün tablosu HTML'i sistem üretir). Satıcı bilgileri `GeneralSettings` + yeni `LegalSettings` (unvan, MERSİS, vergi no, KEP — Faz 13'te tamamlanır; bu fazda alanlar eklenir). Sonuç `content_html` + `content_hash`. **Onay adımında gösterilen önizleme ile kaydedilen metin aynı fonksiyondan üretilir.** Kayıt değiştirilemez: `OrderAgreement` modelinde `updating` olayı exception fırlatır.

---

## 6. Eşzamanlılık

| Risk | Önlem |
|---|---|
| Aynı ürünün son adedini iki kişi alması | `ReserveStockAction`: varyant satırı `lockForUpdate` + `stock_quantity >= qty` kontrolü transaction içinde. Ek güvence: `UPDATE ... SET stock_quantity = stock_quantity - ? WHERE id = ? AND stock_quantity >= ?` ve etkilenen satır sayısı kontrolü. |
| Deadlock | Kilitler sabit sırada: checkout_session → cart → varyantlar (id ASC) → sıra sayacı. `DB::transaction(..., attempts: 3)` deadlock'ta yeniden dener. |
| Çift tıklama / iki sekmeden sipariş | `checkout_sessions` satır kilidi + `order_id` kontrolü; `orders.checkout_session_id` unique (DB seviyesinde son savunma); Livewire butonu `wire:loading.attr="disabled"`. |
| Sipariş numarası çakışması | Sayaç satırı kilidi + `orders.number` unique. |
| Sepet güncellenirken sipariş verilmesi | Sepet satırı kilitli; `AddToCart` / `UpdateQuantity` de sepeti `lockForUpdate` ile kilitler; dönüştürülmüş sepete ekleme reddedilir ve yeni sepet açılır. |
| Rezervasyon iadesi ile geç ödeme yarışı | İkisi de sipariş satırını kilitler; durum kontrolü kilit içinde yapılır (Faz 7). |
| Birleştirme yarışı (iki sekmede giriş) | İki sepet de `lockForUpdate`, misafir sepeti `active` değilse no-op. |

Testler MySQL'de (K-010) çalıştığı için kilit davranışı gerçekçi test edilebilir.

---

## 7. Güvenlik

- **Fiyat bütünlüğü:** İstemciden yalnızca `variant_id`, `quantity`, seçimlerin kimlikleri gelir. Fiyat, KDV, kargo, ek ücretler daima sunucuda hesaplanır; `unit_price_seen` yalnızca uyarı içindir. Livewire public property'lerinde toplamlar **tutulmaz** ya da `#[Locked]` olarak işaretlenir ve sipariş anında yok sayılır.
- **IDOR:** Sepet yalnızca çerez token'ı (hash'lenmiş) veya `customer_id` (`customer` guard) ile çözülür; URL'de sepet id'si yoktur. Adres defteri `AddressPolicy` (sahibi). Sipariş onay sayfası imzalı URL + `access_token` (misafir) veya `OrderPolicy::view`.
- **Livewire:** Tüm model id'leri (`shipping_method_id`, `address_id`) aksiyonda yeniden yetkilendirilip doğrulanır; `#[Locked]` kullanılır.
- **Rate limit** (`RateLimiter::for`):
  - `cart`: 60/dk/oturum (ekleme/güncelleme)
  - `checkout`: 10/dk/oturum ve 30/saat/IP (sipariş verme) — SECURITY.md hedefi
  - `locations`: 120/dk/IP (il/ilçe sorguları)
- **Girdi:** Adres alanlarında uzunluk sınırları, kontrol karakteri temizleme; telefon E.164 normalize; TCKN/VKN algoritma doğrulaması.
- **Kişisel veri:** TCKN `encrypted` cast; loglara adres/telefon/TCKN yazılmaz; `Order` modelinde `$hidden`. Terk edilmiş sepet e-postası yalnızca açık rıza ile (Faz 12/13).
- **Sözleşme metni XSS:** Şablon değişkenleri kaçırılır; admin şablonu Faz 13'te HTML Purifier'dan geçer.
- **Çerez:** `cart_token` şifreli, `httpOnly`, `secure`, `SameSite=Lax`, 30 gün.
- **Toplu atama:** Tüm modellerde `#[Fillable]` açıkça; `status`, `payment_status`, toplam kolonları fillable **değil** (yalnızca Action'lar `forceFill` ile yazar).

---

## 8. Uygulama adımları

### 8.1 Hazırlık
- [ ] DECISIONS.md'ye §2'deki kararları "Önerildi" olarak ekle, kullanıcı onayı al
- [ ] Faz 4 varyant şemasının bu planın beklediği kolonları içerdiğini doğrula (`vat_rate`, `weight_grams`, `desi`, `track_stock`, `stock_quantity`, `allow_backorder`)
- [ ] Müşteri modeli kararını netleştir (Açık soru 1)

### 8.2 Konum verisi
- [ ] İl/ilçe(/mahalle) veri kaynağını seç, lisansını kontrol et, `database/data/tr/` altına JSON olarak ekle
- [ ] `provinces`, `districts`, `neighbourhoods` migration + modeller
- [ ] `TurkeyLocationSeeder` (idempotent: `upsert`)
- [ ] `LocationRepository` (önbellekli) + `ProvinceDistrictSelect` Livewire bileşeni
- [ ] `DistrictBelongsToProvince`, `TurkishPhone`, `TurkishIdentityNumber`, `TurkishTaxNumber` kuralları + birim testleri

### 8.3 Sepet
- [ ] `carts`, `cart_items` migration + modeller + `CartStatus`
- [ ] `EnsureCartCookie` middleware + `CartResolver`
- [ ] `CartPricer`, `CartTotals`, `CartLineData`, `CartAdjustment` sözleşmesi
- [ ] `AddToCartAction`, `UpdateCartItemQuantityAction`, `RemoveCartItemAction`, `ClearCartAction` (sepet kilidi, limitler)
- [ ] `ValidateCartAction` (stok, fiyat değişimi, yayından kalkma) ve sepet sayfasında uyarı gösterimi
- [ ] `MergeGuestCartAction` + `MergeCartOnLogin` listener
- [ ] Livewire: `AddToCartButton`, `CartDrawer`, `CartPage` + `sade` tema view'ları
- [ ] Rate limiter `cart`

### 8.4 Kargo
- [ ] `shipping_methods` migration + model (translatable)
- [ ] `ShippingCalculator` sözleşmesi + 4 hesaplayıcı + `ShippingCalculatorRegistry` + `config/shipping.php`
- [ ] `ListAvailableShippingOptionsAction` (il kısıtı, min/max, ücretsiz kargo eşiği)
- [ ] Filament `ShippingMethodResource` (hesaplayıcıya göre dinamik config formu)
- [ ] Varsayılan seed: "Standart Kargo — sabit, X TL üzeri ücretsiz"

### 8.5 Sipariş şeması ve çekirdek
- [ ] `orders`, `order_items`, `order_addresses`, `order_agreements`, `legal_document_versions`, `order_number_sequences`, `order_status_histories`, `stock_reservations` migration'ları
- [ ] Modeller, enum'lar (`OrderStatus` tam liste — Faz 8 §3), cast'ler (`Money` cast: `MoneyCast` `app/Domain/Shared/Casts`)
- [ ] `OrderAgreement` değiştirilemezlik koruması
- [ ] `GenerateOrderNumberAction`
- [ ] `ReserveStockAction`, `ReleaseStockReservationAction`, `CommitStockReservationAction`
- [ ] `TransitionOrderStatusAction` çekirdeği (geçiş tablosu + history kaydı)
- [ ] `LegalSettings` (satıcı unvanı, adres, MERSİS, vergi dairesi/no, KEP, telefon) + taslak sözleşme şablonları seed
- [ ] `RenderOrderAgreementsAction`

### 8.6 Checkout
- [ ] `CheckoutSettings` + settings migration + Filament sayfası
- [ ] `checkout_sessions` migration + model, `CheckoutStep`
- [ ] `AddressData`, `BillingData`, `AddressRules`, `CheckoutQuote`
- [ ] `StartCheckoutAction`, `SaveCheckoutAddressAction`, `SelectShippingMethodAction`, `SelectPaymentMethodAction`, `BuildCheckoutQuoteAction`
- [ ] `PlaceOrderAction` (§5.4) + `OrderPlaced`
- [ ] Livewire `CheckoutWizard` + 4 adım + `AddressForm`; tek sayfa modu temada
- [ ] Üye için adres defterinden seçim + "bu adresi kaydet"
- [ ] Sözleşme önizleme (`AgreementPreviewController`, modal)
- [ ] Sipariş onay sayfası (imzalı URL) — ödeme yönlendirmesi Faz 7'de bağlanır; bu fazda sahte "manuel" yöntemle uçtan uca çalışır
- [ ] Rate limiter `checkout`, `locations`

### 8.7 Zamanlanmış işler
- [ ] `ReleaseExpiredReservationsJob` (her dakika, `withoutOverlapping`, `onOneServer`)
- [ ] `MarkAbandonedCartsAction` komutu (her 15 dk) + `CartAbandoned` olayı
- [ ] Süresi geçmiş `checkout_sessions` ve 90 günden eski `merged/abandoned` sepetleri temizleme (`model:prune`)

### 8.8 Kapanış
- [ ] Pest testleri (§9) yeşil, `composer check` temiz (Pint, Larastan, Pest)
- [ ] Güvenlik incelemesi (fiyat manipülasyonu, IDOR, rate limit, Livewire locked property)
- [ ] ARCHITECTURE.md veri modeli bölümünü güncelle; SECURITY.md rate limit tablosu; CHANGELOG.md; PLAN.md işaretleri

---

## 9. Pest test planı

**Birim (`tests/Unit/Domain`)**
- `CartPricer`: KDV dahil/hariç modlar, karışık KDV oranları (%1, %10, %20), satır bazlı KDV yuvarlaması, indirimin `allocate` ile dağıtımı (kuruş kaybı yok), `vat_breakdown` toplamı = `vat_total`.
- Kargo hesaplayıcıları: sabit; ağırlık dilimleri ve sınır değerler (tam 1000 g); desi = max(desi, kg) kuralı; bölge/il önceliği (il > bölge > default); `free_over_amount` eşiğin tam üstü/altı; il kısıtı.
- `TurkishIdentityNumber` / `TurkishTaxNumber`: geçerli/geçersiz örnekler, 0 ile başlayan TCKN reddi.
- `GenerateOrderNumberAction`: biçim, yıl dönümünde sayaç sıfırlanması (`travelTo`), önek doğrulaması.

**Feature (`tests/Feature/Cart`, `tests/Feature/Checkout`)**
- Misafir sepete ekler → çerez set edilir; çerez olmadan başka sepet görülemez.
- Stoktan fazla ekleme reddedilir; `max_quantity_per_line` sınırı.
- Giriş yapınca misafir sepeti birleşir (aynı varyant adetleri toplanır, stokla sınırlanır).
- Ürün fiyatı sepetteyken değişir → `PriceChanged` uyarısı, toplam yeni fiyatla.
- Ürün yayından kalkar → checkout başlatılamaz.
- Misafir checkout kapalıyken misafir yönlendirilir.
- Kurumsal fatura: VKN/vergi dairesi zorunlu; ilçe başka ile aitse hata.
- **Fiyat manipülasyonu:** Livewire state'inde toplam/fiyat değiştirilerek gönderilir → sipariş sunucu fiyatıyla oluşur (veya `QuoteChanged`).
- Onay sonrası fiyat değişirse `QuoteChanged` ve sipariş oluşmaz.
- Sözleşme kutuları işaretlenmeden sipariş oluşmaz.
- **Başarılı sipariş:** order + items + 2 address + 2 agreement + history + reservation; stok düşmüş; sepet `converted`; numara `TSB-2026-000001` (config `STORE_ORDER_PREFIX=TSB`).
- **Snapshot:** Sipariş sonrası ürün adı/fiyatı/KDV/il adı değiştirilir → sipariş satırları ve sözleşme metni değişmez; `content_hash` tutarlı; `OrderAgreement` güncelleme denemesi exception.
- **İdempotency:** Aynı checkout session ile `PlaceOrderAction` iki kez → tek sipariş, aynı nesne.
- **Son adet:** stok 1, iki ayrı sepet sırayla sipariş verir → ikincisi `InsufficientStock`, stok 0 (negatif değil).
- **Gerçek eşzamanlılık (isteğe bağlı, `@group concurrency`):** iki ayrı süreç/bağlantı ile aynı varyantın son adedi → yalnızca bir sipariş. CI'da ayrı job.
- Rezervasyon süresi dolar (`travelTo`) → job stok iade eder, sipariş `cancelled`, history kaydı.
- Rate limit: 11. sipariş denemesi 429.
- IDOR: başka kullanıcının adresini `address_id` ile seçmeye çalışmak → 403; misafir onay sayfası imzasız/yanlış token → 403/404.
- Terk edilmiş sepet: `abandoned_after_minutes` sonra `abandoned`, olay tetiklenir; e-posta yoksa olay yok.

---

## 10. Kabul kriterleri

- [ ] Misafir ve üye, ürün sepetten sipariş oluşturmaya kadar `sade` temada uçtan uca ilerleyebiliyor (mobil dahil).
- [ ] Sepet ve sipariş toplamları her durumda sunucuda hesaplanıyor; istemci verisiyle fiyat değiştirilemiyor (test kanıtlı).
- [ ] Hiçbir senaryoda stok negatife düşmüyor; ödenmeyen siparişin stoğu süre sonunda iade ediliyor.
- [ ] Aynı checkout'tan ikinci sipariş oluşmuyor.
- [ ] Sipariş no `{prefix}-{YYYY}-{NNNNNN}` biçiminde, benzersiz ve sıralı.
- [ ] Sipariş; ürün, fiyat, KDV, adres (metin olarak il/ilçe), kargo yöntemi ve sözleşme metinlerinin değişmez snapshot'ını içeriyor.
- [ ] Ön bilgilendirme formu ve mesafeli satış sözleşmesi, kabul zamanı + IP + user agent + hash ile siparişe bağlı.
- [ ] Bireysel ve kurumsal fatura bilgisi doğru doğrulanıp kaydediliyor.
- [ ] Kargo yöntemleri admin panelden 4 hesaplayıcı tipiyle yönetilebiliyor.
- [ ] `composer check` temiz; güvenlik incelemesi bulguları kapatılmış.

---

## 11. Açık sorular

1. ~~**Müşteri modeli**~~ — **Karar verildi (K-012, 2026-11-29):** ayrı `customers` tablosu + `customer` guard. Plan buna göre güncellendi.
2. **İl/ilçe/mahalle veri kaynağı ve lisansı:** Hangi açık veri seti (ör. topluluk tarafından derlenmiş JSON'lar, PTT posta kodu verisi)? Mahalle seviyesi zorunlu mu, yoksa serbest metin yeterli mi? PTT verisinin kullanım koşulları **doğrulanacak**.
3. **TCKN toplama:** Bireysel faturada TCKN istenmeli mi? e-Arşiv faturada TCKN yoksa kullanılan genel değer uygulaması ve yasal zorunluluk **mali müşavir/GİB mevzuatından doğrulanacak**. KVKK açısından varsayılan `optional` öneriliyor.
4. **Kargo ve ek hizmet KDV oranları:** Kargo ücreti, kapıda ödeme ücreti ve hediye paketi için KDV oranı (%20 varsayıldı) ve bunların faturada ayrı satır olarak gösterilmesi muhasebe ile **doğrulanacak**.
5. **Desi hesabı:** Kargo firmalarının desi formülü ve "desi/ağırlık hangisi büyükse" kuralı firma bazında farklı olabilir — anlaşmalı firmanın sözleşmesinden **doğrulanacak**.
6. **Rezervasyon süreleri:** Kartlı ödeme için 30 dk, havale için 48 saat uygun mu?
7. **Tek sayfa checkout** `sade` temada da olacak mı, yoksa yalnızca `zarif` gibi temalarda mı?
8. **Ön sipariş (`allow_backorder`)** ürünlerde stok düşümü nasıl? (Öneri: rezervasyon açılmaz, satırda `is_backorder` işareti.)
9. **Sözleşme şablon içerikleri** Faz 13'e kadar avukat onaylı mı olacak, yoksa yayın öncesi mi tamamlanacak? (Yayına alma Faz 13 tamamlanmadan yapılmamalı.)
