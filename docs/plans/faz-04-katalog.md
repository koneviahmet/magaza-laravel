# Faz 4 — Katalog (kategori, marka, ürün, özellik, varyant, stok) · Uygulama Planı

> Üst plan: [../PLAN.md](../PLAN.md) → Faz 4 · Önceki faz: [faz-03-yonetim-paneli.md](faz-03-yonetim-paneli.md) · Mimari: [../ARCHITECTURE.md](../ARCHITECTURE.md) · Güvenlik: [../SECURITY.md](../SECURITY.md)
>
> **İşaretler:** `[ ]` yapılmadı · `[x]` tamamlandı · `[~]` devam ediyor · `[-]` iptal/ertelendi
> **"Doğrulanacak"**: Kurulu olmayan bir paketin (Filament, nested set, çeviri eklentisi) sürüme özgü API'si; uygulama sırasında teyit edilecek.

---

## 1. Amaç ve kapsam

**Amaç:** Mağazanın satacağı her şeyi tanımlayan, çok dilli, varyantlı, stok takipli ve fiyat geçmişi tutan **katalog domain'ini** (`app/Domain/Catalog`) ve bunun yönetim paneli ekranlarını kurmak. Sepet (Faz 6), sipariş (Faz 8), tema (Faz 5) ve yasal fiyat gösterimi (Faz 13) bu domain'in sağladığı Action/sorgu/olaylar üzerine kurulur.

### Kapsam

| Başlık | Bu fazda |
|---|---|
| Kategoriler | Sınırsız alt kategori (nested set), sıralama, görsel/banner, SEO alanları, kategoriye bağlı filtre özellikleri |
| Markalar | Ad, slug, logo, açıklama, SEO |
| Ürünler | Ad, slug, kısa/uzun açıklama (temizlenmiş zengin metin), SKU, barkod, galeri, video bağlantısı, durum (taslak/yayında/arşiv), zamanlanmış yayın, KDV oranı, öne çıkan |
| Özellikler (attribute) | Malzeme, boncuk sayısı, boncuk ölçüsü, imame, püskül… — tipli (seçim, çoklu seçim, sayı, metin, evet/hayır), filtrelenebilir, varyant ekseni olabilir |
| Varyantlar | Seçenek kombinasyonları (ör. boncuk ölçüsü × püskül rengi), varyant bazlı SKU/fiyat/stok/görsel, kombinasyon üretici |
| Stok | Takip aç/kapat, ekle-yaz (append-only) stok hareketleri, düşük stok eşiği + olay, ön sipariş (backorder) |
| Fiyat | Liste fiyatı, indirimli fiyat + tarih aralığı, maliyet (yalnızca yetkiliye), KDV oranı; **fiyat geçmişi kaydı** (Faz 13'teki "son 30 günün en düşük fiyatı" için veri bugünden toplanır) |
| İlişkili ürünler | İlgili / çapraz satış / üst satış |
| Ürün rozetleri | Yeni, çok satan, sınırlı sayıda, el yapımı… (manuel, tarih aralıklı) |
| İçe/dışa aktarma | Filament Import/Export (CSV; dışa aktarmada XLSX) |
| Yorumlar | Model, moderasyon ekranı, puan özeti; gönderim Action'ı + FormRequest (mağaza formu Faz 5'te) |
| Arama | Veritabanı tabanlı arama sorgusu (normalize edilmiş `search_text` + MySQL FULLTEXT); Scout'a geçiş için arayüz |
| Panel | Katalog kaynakları, düşük stok widget'ı, katalog ayarları sayfası |

### Kapsam dışı

- Mağaza önyüzü sayfaları (kategori listesi, ürün detay, filtre UI) → **Faz 5**. Bu faz yalnızca bunların kullanacağı sorgu sınıflarını (`ProductQuery`, `CategoryTree`, `FacetQuery`) sağlar.
- Sepette stok ayırma (rezervasyon), siparişte stok düşümü → **Faz 6/8** (bu fazdaki `RecordStockMovementAction` çekirdeğini kullanırlar).
- Kampanya/kupon fiyat kuralları, müşteri grubu fiyatı → **Faz 10** (`PriceResolver` genişletme noktası bırakılır).
- "Son 30 günün en düşük fiyatı" **gösterimi** → Faz 13 (veri bu fazda toplanır).
- "Stok gelince haber ver" → Faz 9 (`ProductBackInStock` olayı bu fazda yayınlanır).
- "Çok satan" rozetinin otomatik hesaplanması → Faz 8 sonrası (sipariş verisi gerekir).
- Laravel Scout + Meilisearch → ileride (Faz 15); bu fazda yalnızca arayüz.
- Çoklu depo / lokasyon bazlı stok → kapsam dışı (açık soru §10).
- Dijital/indirilebilir ürün, abonelik, paket (bundle) ürün → kapsam dışı.

---

## 2. Ön koşullar / bağımlılıklar

| Gereken | Kaynak | Not |
|---|---|---|
| Filament paneli, `NavigationGroup::Catalog`, Policy kayıt deseni, `notifications` tablosu | Faz 3 | İçe/dışa aktarma bildirimleri `notifications` tablosunu kullanır |
| Faz 3 dashboard'u | Faz 3 | `LowStockWidget` buraya eklenir |
| `Money` VO, `VatCalculator`, `Currency` enum | Faz 2 ✅ | Tüm fiyat hesapları |
| `CommerceSettings` (`prices_include_vat`, `vat_rates`, `default_vat_rate`, `show_out_of_stock`) | Faz 2 ✅ | KDV oranı doğrulaması ve listeleme |
| `store()` (`currency()`, `locales()`, `defaultLocale()`, `pricesIncludeVat()`) | Faz 2 ✅ | |
| `spatie/laravel-translatable` 6.15 (`HasTranslations`, `#[Translatable]` attribute mevcut) | ✅ kurulu | Çeviri alanları JSON |
| `spatie/laravel-medialibrary` 11.23 + `media` tablosu, kuyrukta dönüşüm | ✅ kurulu | Görseller, WebP dönüşümleri Horizon kuyruğunda |
| `spatie/laravel-activitylog` 5.1 | ✅ kurulu | Fiyat/stok/durum değişiklikleri |
| Olay altyapısı (Faz 2 maddesi) | ⚪ | Bu fazda ilk domain olayları (`StockLow` vb.) yazılır; Faz 2 maddesi bununla birlikte kapanabilir |
| `Permissions::ManageCatalog` (Admin, Editör) | ✅ | Yeni yetki önerileri §8 ve §10 |

---

## 3. Kurulacak paketler

| Paket | Neden | Not |
|---|---|---|
| `kalnoy/nestedset` | Kategori ağacı (nested set): tek sorguda alt ağaç, breadcrumb, ata/torun sorguları | Laravel 13 desteği **doğrulanacak**. Desteklemiyorsa yedek: `staudenmeir/laravel-adjacency-list` (parent_id + recursive CTE; MySQL 8 ve PostgreSQL destekler) |
| `symfony/html-sanitizer` | Zengin metin (ürün/kategori açıklaması) kaydedilirken izinli etiket listesine göre temizleme (XSS) | SECURITY.md "HTML Purifier" diyor; Symfony bileşeni aktif bakımlı ve bağımlılıksızdır → SECURITY.md güncellenir. Alternatif: `stevebauman/purify` |
| Filament çeviri eklentisi — `lara-zeus/spatie-translatable` (resmî eklentinin topluluk devamı) | Formlarda dil değiştirici (TR/EN sekmesi) | Filament 5 desteği **doğrulanacak**. **Önerilen yol:** eklentisiz, kendi `TranslatableInput` yardımcımız (her dil için `name.tr`, `name.en` alanları sekmelerde) — bağımlılık riski yok, Action'a dizi olarak gider (§6 C1) |
| (Faz 3'ten) `filament/spatie-laravel-media-library-plugin` | `SpatieMediaLibraryFileUpload`, galeri sıralama | |
| — (kurulmaz) `spatie/laravel-sluggable` | Çevrilebilir slug ve dile göre benzersizlik kendi `SlugGenerator`'ımızla daha kontrollü | |
| — (kurulmaz) `maatwebsite/excel` | Filament'in yerleşik Import/Export'u yeterli (dışa aktarmada XLSX dahil, **doğrulanacak**) | |

---

## 4. Veri modeli

### 4.1 Genel kurallar

- **Para:** tüm fiyat kolonları `unsignedBigInteger`, **kuruş**; para birimi sitenin para birimidir (`store()->currency()`), satır başına para birimi kolonu yok. Modelde `MoneyCast` ile `Money` döner. Ürün varken para birimi değiştirilemez (Faz 3 E3'teki kilit burada etkinleşir).
- **Fiyat anlamı:** `CommerceSettings::prices_include_vat = true` ise girilen fiyat KDV dahil (brüt) kabul edilir; net/KDV `VatCalculator` ile türetilir. Hangi anlamla saklandığı, ayar değişse bile tutarsızlık olmasın diye ürün satırında değil **ayarda** tutulur ve ayar ürün varken kilitlenir (açık soru §10).
- **Çeviri:** `name`, `slug`, `short_description`, `description`, `meta_title`, `meta_description` gibi alanlar `json` kolon + `HasTranslations` (`#[Translatable(...)]` attribute'u veya `$translatable` dizisi). Varsayılan dil (`store()->defaultLocale()`) zorunlu, diğerleri isteğe bağlı; eksik çeviri varsayılan dile düşer (`fallback_locale`).
- **Çevrilebilir slug benzersizliği:** `UniqueTranslatableSlug` kuralı + `SlugGenerator` ile **dil başına** benzersiz (`where("slug->{$locale}", ...)`). MySQL 8'de varsayılan dil için fonksiyonel index: `((CAST(slug->>'$.tr' AS CHAR(191)) COLLATE utf8mb4_bin))` — migration'da sürücüye göre (`pgsql` için `((slug->>'tr'))`). Karar önerisi **K-018**.
- **Silme:** katalog varlıkları `softDeletes`; fiziksel silme yok (sipariş satırları ürün adını kopyalasa da raporlar ve yönlendirmeler için).
- **Aktivite:** `Product`, `ProductVariant`, `Category`, `Brand`, `Attribute` → `LogsActivity` (`logOnlyDirty`, büyük metin alanları — `description` — loglanmaz, yalnızca "değişti" bilgisi).
- **Domain modelleri** `app/Domain/Catalog/Models` altında; factory bağlantısı `#[UseFactory]` attribute'u veya `newFactory()` ile (Laravel 13'te attribute desteği **doğrulanacak**); Policy kaydı `Gate::policy()` ile (otomatik keşif `App\Models` dışını bulmaz).

### 4.2 Tablolar

#### `categories`
| Kolon | Tip | Index / FK | Not |
|---|---|---|---|
| `id` | `bigIncrements` | PK | |
| `parent_id` | `unsignedBigInteger` nullable | FK `categories.id` `restrictOnDelete` | nestedset `nestedSet()` makrosu `_lft`, `_rgt`, `parent_id` ekler |
| `_lft`, `_rgt` | `unsignedInteger` | index (`_lft`,`_rgt`,`parent_id`) | |
| `name` | `json` | | Çeviri: "Kehribar Tesbihler" |
| `slug` | `json` | fonksiyonel index (varsayılan dil) | "kehribar-tesbihler" |
| `description` | `json` nullable | | Temizlenmiş HTML |
| `meta_title`, `meta_description` | `json` nullable | | |
| `is_active` | `boolean` default true | index | |
| `show_in_menu` | `boolean` default true | | |
| `timestamps`, `softDeletes` | | | |
| Medya | `image` (tek), `banner` (tek) koleksiyonları | | |

#### `brands`
| Kolon | Tip | Index / FK | Not |
|---|---|---|---|
| `id` | PK | | |
| `name` | `string(120)` | | Marka adı çevrilmez (ör. "Oltu Usta Atölyesi") |
| `slug` | `string(140)` | unique | |
| `description` | `json` nullable | | Çeviri |
| `website` | `string` nullable | | `https://` zorunlu |
| `is_active` | `boolean` | index | |
| `position` | `unsignedInteger` default 0 | | |
| `meta_title`, `meta_description` | `json` nullable | | |
| `timestamps`, `softDeletes` | | | Medya: `logo` |

#### `attributes` (özellik tanımları)
| Kolon | Tip | Index / FK | Not |
|---|---|---|---|
| `id` | PK | | |
| `code` | `string(64)` | unique | Makine adı: `material`, `bead_count`, `bead_size_mm`, `tassel_type`, `imame_type` |
| `name` | `json` | | "Malzeme", "Boncuk sayısı" |
| `type` | `string(20)` | | `AttributeType` enum: `select`, `multiselect`, `number`, `text`, `boolean` |
| `unit` | `string(16)` nullable | | `mm`, `gr` |
| `is_filterable` | `boolean` | index | Kategori sayfasında filtre olur |
| `is_variant_option` | `boolean` | | Varyant ekseni olabilir (yalnızca `select`) |
| `is_visible_on_product` | `boolean` default true | | Ürün detayındaki özellik tablosunda |
| `position` | `unsignedInteger` | | |
| `timestamps`, `softDeletes` | | | |

#### `attribute_values` (seçim tipli özelliklerin değerleri)
| Kolon | Tip | Index / FK | Not |
|---|---|---|---|
| `id` | PK | | |
| `attribute_id` | FK `attributes.id` `cascadeOnDelete` | index | |
| `value` | `json` | | "Sıkma Kehribar", "Damla Kehribar", "Oltu Taşı", "Kuka", "Sedef", "Gümüş" |
| `slug` | `string(100)` | unique (`attribute_id`,`slug`) | Filtre URL'leri: `?malzeme=damla-kehribar` |
| `swatch` | `string(7)` nullable | | Renk değerleri için hex (#c68e17) |
| `position` | `unsignedInteger` | | |
| `timestamps` | | | |

#### `category_attribute` (kategoride hangi filtreler görünsün)
`category_id` FK cascade, `attribute_id` FK cascade, `position`; PK (`category_id`,`attribute_id`).

#### `products`
| Kolon | Tip | Index / FK | Not |
|---|---|---|---|
| `id` | PK | | |
| `status` | `string(16)` | index (`status`,`published_at`) | `ProductStatus`: `draft`, `published`, `archived` |
| `published_at` | `timestamp` nullable | ↑ | Gelecek tarih = zamanlanmış yayın |
| `name`, `slug` | `json` | slug fonksiyonel index | "Damla Kehribar Tesbih 33'lük — Gümüş Püsküllü" |
| `short_description`, `description` | `json` nullable | | Açıklama temizlenmiş HTML |
| `meta_title`, `meta_description` | `json` nullable | | |
| `brand_id` | FK `brands.id` nullable `nullOnDelete` | index | |
| `primary_category_id` | FK `categories.id` nullable `nullOnDelete` | index | Breadcrumb ve canonical için ana kategori |
| `has_variants` | `boolean` default false | | Panelde form modu; false iken tek "varsayılan varyant" vardır |
| `vat_rate` | `unsignedTinyInteger` | | `CommerceSettings::vat_rates` içinde olmalı |
| `is_featured` | `boolean` | index | Ana sayfa vitrini |
| `video_url` | `string(255)` nullable | | Yalnızca YouTube/Vimeo `https` (izinli host listesi) |
| `min_price`, `max_price` | `unsignedBigInteger` nullable | `min_price` index | **Türetilmiş** (aktif varyantların güncel efektif fiyatı) — listeleme/sıralama için; yalnızca `RefreshProductAggregatesAction` yazar |
| `in_stock` | `boolean` | index | Türetilmiş |
| `rating_average` | `unsignedSmallInteger` nullable | | Türetilmiş, ×100 (467 = 4,67) — float yok |
| `reviews_count` | `unsignedInteger` default 0 | | Türetilmiş |
| `search_text` | `text` | FULLTEXT (yalnızca MySQL) | Türetilmiş: tüm dillerdeki ad + SKU'lar + barkodlar + marka + özellik değerleri, `mb_strtolower(..., 'tr')` ile normalize |
| `position` | `integer` default 0 | | Manuel sıralama |
| `timestamps`, `softDeletes` | | | Medya: `gallery` (çoklu, sıralı) |

#### `category_product`
`category_id` FK cascade, `product_id` FK cascade, `position` (kategori içi sıralama); PK (`category_id`,`product_id`), index `product_id`. `primary_category_id` her zaman bu pivotta da bulunur (Action kuralı).

#### `product_attribute_values` (ürün düzeyinde özellik değerleri — varyant ekseni olmayanlar)
| Kolon | Tip | Index / FK | Not |
|---|---|---|---|
| `id` | PK | | |
| `product_id` | FK cascade | index (`product_id`,`attribute_id`) | |
| `attribute_id` | FK cascade | index (`attribute_id`,`attribute_value_id`) → filtre sorgusu | |
| `attribute_value_id` | FK `attribute_values.id` nullable cascade | ↑ | `select`/`multiselect` (multiselect = birden çok satır) |
| `value_number` | `decimal(12,3)` nullable | index (`attribute_id`,`value_number`) | `number`: boncuk ölçüsü 8.000 mm, ağırlık 42.500 gr (para değil → decimal uygun) |
| `value_text` | `json` nullable | | `text`: menşei "Erzurum" (çeviri) |
| `value_boolean` | `boolean` nullable | | `boolean`: "El işçiliği kazaziye" evet |

Unique: (`product_id`,`attribute_id`,`attribute_value_id`). Tip ↔ dolu kolon tutarlılığı Action'da doğrulanır.

#### `product_option_attributes` (ürünün varyant eksenleri)
`product_id` FK cascade, `attribute_id` FK restrict (eksen olarak kullanılan özellik silinemez), `position`; PK (`product_id`,`attribute_id`).

#### `product_variants`
| Kolon | Tip | Index / FK | Not |
|---|---|---|---|
| `id` | PK | | Sepet/sipariş satırları **her zaman** varyanta bağlanır |
| `product_id` | FK `products.id` `cascadeOnDelete` | index | |
| `sku` | `string(64)` | unique | "TSB-DKH-33-8MM-GMS" |
| `barcode` | `string(64)` nullable | index | EAN-13 doğrulaması (isteğe bağlı) |
| `option_signature` | `string(191)` | unique (`product_id`,`option_signature`) | Sıralı `attribute_id:value_id` birleşimi (ör. `4:17|6:31`); varsayılan varyantta `default` — aynı kombinasyonun iki kez oluşmasını engeller |
| `price` | `unsignedBigInteger` | | Liste fiyatı, kuruş |
| `sale_price` | `unsignedBigInteger` nullable | | `< price` olmalı |
| `sale_starts_at`, `sale_ends_at` | `timestamp` nullable | | İkisi de boşsa indirim süresiz; `ends > starts` |
| `cost_price` | `unsignedBigInteger` nullable | | Yalnızca `ViewReports` yetkisine görünür |
| `track_stock` | `boolean` default true | | Kapalıysa stok sınırsız kabul |
| `stock_quantity` | `integer` default 0 | index | İşaretli (backorder'da eksiye düşebilir); yalnızca `RecordStockMovementAction` yazar |
| `allow_backorder` | `boolean` default false | | Ön sipariş |
| `backorder_available_at` | `date` nullable | | "Tahmini tedarik: 15 Aralık" |
| `low_stock_threshold` | `unsignedInteger` nullable | | Boşsa `CatalogSettings::low_stock_threshold` |
| `weight_grams` | `unsignedInteger` nullable | | Faz 6 kargo (desi/ağırlık) |
| `media_id` | FK `media.id` nullable `nullOnDelete` | | Ürün galerisinden seçilen varyant görseli |
| `is_default` | `boolean` | | Ürün başına tam bir tane (Action kuralı) |
| `is_active` | `boolean` | | |
| `position` | `unsignedInteger` | | |
| `timestamps`, `softDeletes` | | | |

#### `product_variant_attribute_value` (varyantın eksen değerleri)
`product_variant_id` FK cascade, `attribute_id` FK restrict, `attribute_value_id` FK restrict; PK (`product_variant_id`,`attribute_id`), index (`attribute_value_id`).

#### `stock_movements` (yalnızca ekleme — güncellenmez, silinmez)
| Kolon | Tip | Index / FK | Not |
|---|---|---|---|
| `id` | PK | | |
| `product_variant_id` | FK `restrictOnDelete` | index (`product_variant_id`,`created_at`) | |
| `type` | `string(20)` | index | `StockMovementType`: `initial`, `adjustment`, `restock`, `sale`, `cancellation`, `return`, `import`, `correction` |
| `quantity` | `integer` | | İşaretli fark (+5, −1) |
| `quantity_after` | `integer` | | Hareket sonrası stok (denetim ve tutarlılık kontrolü) |
| `reason` | `string(255)` nullable | | "Sayım farkı", "Fuar dönüşü" |
| `reference_type`, `reference_id` | `nullableMorphs` | | Faz 8: sipariş/iade |
| `user_id` | FK `users.id` nullable `nullOnDelete` | | İşlemi yapan yönetici |
| `created_at` | `timestamp` | | `updated_at` yok |

#### `variant_price_history`
| Kolon | Tip | Index / FK | Not |
|---|---|---|---|
| `id` | PK | | |
| `product_variant_id` | FK cascade | index (`product_variant_id`,`effective_from`) | |
| `price`, `sale_price` | `unsignedBigInteger` (+ nullable) | | O anki değerler |
| `effective_price` | `unsignedBigInteger` | | O andaki satış fiyatı |
| `effective_from` | `timestamp` | | Değişiklik veya indirim başlangıç/bitiş anı |
| `user_id` | FK nullable `nullOnDelete` | | |

> İndirim tarih aralığı başlayınca/bitince efektif fiyat değişir ama satır değişmez → zamanlanmış komut (`catalog:refresh-scheduled`, 5 dk) hem `published_at`'i gelen ürünleri hem başlayan/biten indirimleri işler: geçmiş kaydı + `min_price`/`max_price` yenileme.

#### `product_relations`
`id`, `product_id` FK cascade, `related_product_id` FK cascade, `type` (`ProductRelationType`: `related`, `cross_sell`, `up_sell`), `position`; unique (`product_id`,`related_product_id`,`type`); `product_id ≠ related_product_id` (Action kuralı).

#### `badges` ve `badge_product`
- `badges`: `id`, `code` string unique (`new`, `handmade`, `limited`, `bestseller`), `name` json ("El Yapımı", "Sınırlı Sayıda"), `color` string(7), `position`, `is_active`, `timestamps`.
- `badge_product`: `badge_id` FK cascade, `product_id` FK cascade, `starts_at`/`ends_at` nullable; PK (`badge_id`,`product_id`).
- "Yeni" rozeti ayrıca otomatik: `created_at` son `CatalogSettings::new_badge_days` gün içinde (sorgu düzeyinde, satır yazılmaz).

#### `product_reviews`
| Kolon | Tip | Index / FK | Not |
|---|---|---|---|
| `id` | PK | | |
| `product_id` | FK cascade | index (`product_id`,`status`) | |
| `customer_id` | `unsignedBigInteger` nullable | index | FK Faz 9'da eklenir (müşteri tablosu kararı açık — Faz 3 §10) |
| `author_name` | `string(80)` | | Görünen ad ("Ahmet K.") |
| `author_email` | `string` nullable | | **Panelde gizli**, yalnızca iletişim için; KVKK silme kapsamında |
| `rating` | `unsignedTinyInteger` | | 1–5 |
| `title` | `string(120)` nullable | | Düz metin |
| `body` | `text` | | Düz metin (HTML kabul edilmez) |
| `locale` | `string(5)` | | |
| `status` | `string(16)` | index | `ReviewStatus`: `pending`, `approved`, `rejected` |
| `is_verified_purchase` | `boolean` | | Faz 8'de siparişten doldurulur |
| `reply` | `text` nullable | | Mağaza yanıtı |
| `moderated_by` | FK `users.id` nullable `nullOnDelete` | | |
| `moderated_at` | `timestamp` nullable | | |
| `timestamps`, `softDeletes` | | | |

### 4.3 İlişki özeti

```
categories (nested set) ─< category_product >─ products ─< product_variants ─< stock_movements
categories ─< category_attribute >─ attributes ─< attribute_values      │         └─< variant_price_history
brands ─< products ─< product_attribute_values >─ attributes / attribute_values
products ─< product_option_attributes >─ attributes
product_variants ─< product_variant_attribute_value >─ attribute_values
products ─< product_relations >─ products        products ─< badge_product >─ badges
products ─< product_reviews                      products/variants/categories/brands ─< media
```

### 4.4 Yeni ayar grubu: `catalog` (`CatalogSettings`)

| Alan | Tip | Varsayılan |
|---|---|---|
| `low_stock_threshold` | int | 3 (tesbihlerde stok genelde düşük/tek parça) |
| `new_badge_days` | int | 30 |
| `products_per_page` | int | 24 |
| `reviews_enabled` | bool | true |
| `reviews_require_approval` | bool | true |
| `max_variant_combinations` | int | 100 (kombinasyon patlamasına sınır) |

### 4.5 Tesbih örnek verisi (seeder)

- **Kategoriler:** Tesbihler › Kehribar (Damla, Sıkma, Fosil) · Oltu Taşı · Kuka · Sedef · Gümüş · Abanoz · Kuka & Gümüş İşlemeli · Aksesuarlar (Püskül, İmame, Tesbih kutusu).
- **Özellikler:** Malzeme (select) · Boncuk sayısı (select: 33, 45, 66, 99) · Boncuk ölçüsü (number, mm) · Boncuk şekli (select: küre, arpa, kesme, fıçı, silindir) · Renk (select + swatch) · İmame tipi (select: aynı taş, gümüş, tuğralı gümüş, kazaziye) · Püskül tipi (select: gümüş püskül, ipek püskül, kazaziye püskül, kamçı) · Püskül rengi (select, varyant ekseni) · Ağırlık (number, gr) · El işçiliği (boolean) · Menşei (text) · Sertifikalı (boolean).
- **Örnek ürün 1 (varyantlı):** "Sıkma Kehribar Tesbih" — eksenler: Boncuk ölçüsü ✕ Püskül rengi → 8 mm/Siyah, 8 mm/Bordo, 10 mm/Siyah, 10 mm/Bordo; her varyantın kendi SKU, fiyat (10 mm daha pahalı) ve stoğu.
- **Örnek ürün 2 (tek parça):** "Damla Kehribar 33'lük Kazaziye Püsküllü" — varyantsız, stok 1, rozet "Sınırlı Sayıda", "El Yapımı".
- **Örnek ürün 3 (ön sipariş):** "Oltu Taşı 99'luk Gümüş İmameli" — stok 0, `allow_backorder`, tedarik tarihi.

---

## 5. Oluşturulacak dosyalar

### 5.1 Domain (`app/Domain/Catalog`)

**Models/** — `Category.php` (NodeTrait, HasTranslations, InteractsWithMedia, SoftDeletes, LogsActivity), `Brand.php`, `Attribute.php`, `AttributeValue.php`, `Product.php`, `ProductVariant.php`, `ProductAttributeValue.php`, `StockMovement.php` (yalnızca `created_at`; `update`/`delete` exception), `VariantPriceHistory.php`, `ProductRelation.php`, `Badge.php`, `ProductReview.php`. Scope'lar: `Product::scopePublished()` (status=published ∧ published_at ≤ now), `scopeVisible()` (+ `show_out_of_stock` ayarı), `ProductReview::scopeApproved()`.

**Enums/** — `ProductStatus.php` (`label()`, `color()`), `AttributeType.php`, `StockMovementType.php` (`isInbound()`), `ProductRelationType.php`, `ReviewStatus.php`.

**Data/** (readonly DTO) — `CategoryData`, `BrandData`, `AttributeData`, `AttributeValueData`, `ProductData` (çeviri dizileri, kategori ID'leri, özellik değerleri), `VariantData` (fiyatlar `Money`), `StockAdjustmentData`, `ReviewData`, `ImportRowData`.

**Actions/**
| Alan | Action'lar |
|---|---|
| Kategori | `CreateCategoryAction`, `UpdateCategoryAction`, `MoveCategoryAction` (yeni ebeveyn/sıra; kendi alt ağacına taşımayı engeller), `DeleteCategoryAction` (alt kategori veya ürün varsa engeller ya da ürünleri hedef kategoriye taşır — açık soru) |
| Marka | `CreateBrandAction`, `UpdateBrandAction`, `DeleteBrandAction` |
| Özellik | `CreateAttributeAction`, `UpdateAttributeAction` (tip değişimi kullanımdaysa engellenir), `DeleteAttributeAction` (varyant ekseniyse engellenir), `SyncAttributeValuesAction` |
| Ürün | `CreateProductAction` (varsayılan varyant + `initial` stok hareketi dahil, transaction), `UpdateProductAction`, `PublishProductAction` (yayın kontrol listesi: ad, slug, ≥1 aktif varyant, fiyat > 0, ≥1 görsel — açık soru), `UnpublishProductAction`, `ArchiveProductAction`, `DuplicateProductAction` (taslak olarak, yeni SKU son eki), `DeleteProductAction` (soft), `SyncProductCategoriesAction`, `SyncProductAttributesAction`, `SyncProductRelationsAction`, `SyncProductBadgesAction`, `RefreshProductAggregatesAction` (min/max fiyat, `in_stock`, `search_text`, puan) |
| Varyant | `GenerateVariantsAction` (eksen değerlerinin kartezyen çarpımı, var olan imzaları atlar, `max_variant_combinations` sınırı, SKU deseni `{base}-{slug1}-{slug2}`), `CreateVariantAction`, `UpdateVariantAction`, `UpdateVariantPricingAction` (değişiklikte `variant_price_history` + `ProductPriceChanged`), `DeleteVariantAction` (son aktif varyant silinemez; stok hareketi varsa soft delete) |
| Stok | `RecordStockMovementAction` (**çekirdek**: `DB::transaction` + varyant satırında `lockForUpdate()`, `quantity_after` hesaplar, backorder kapalıyken eksiye düşmeyi reddeder, eşik geçişinde olay yayınlar — Faz 6/8 de bunu kullanır), `AdjustStockAction` (panel: +/− ve neden), `SetStockLevelAction` (sayım: hedef miktar → fark hareketi) |
| Yorum | `SubmitReviewAction` (düz metne indirger, ayara göre `pending`/`approved`), `ApproveReviewAction`, `RejectReviewAction`, `ReplyToReviewAction`, `RecalculateProductRatingAction` |
| İçe aktarma | `ImportProductRowAction` (satırı `ImportRowData`'ya çevirir, `ProductRules` ile doğrular, SKU'ya göre upsert, Create/Update Action'larını çağırır) |
| Zamanlanmış | `ProcessScheduledCatalogChangesAction` (zamanı gelen yayınlar, başlayan/biten indirimler) |

**Pricing/** — `VariantPrice.php` (VO: `list()`, `effective(?CarbonInterface $at)`, `isOnSale()`, `discountPercent()`, `net()`, `vat()` — `Money` + `VatCalculator`), `PriceResolver.php` (Faz 10 kampanyaları için genişletme noktası; şimdilik yalnızca varyant fiyatı).

**Queries/** — `ProductQuery.php` (yayında, kategori + alt ağaç, marka, özellik filtreleri, fiyat aralığı, sıralama: yeni/fiyat/çok satan(Faz 8)/puan), `CategoryTree.php` (önbellekli ağaç; kategori değişince `CategoryChanged` ile önbellek sürümü artırılır), `FacetQuery.php` (bir ürün kümesi için özellik değerleri ve sayıları), `ProductSearch.php` (arayüz `ProductSearchEngine` + `DatabaseProductSearch` uygulaması; ileride `ScoutProductSearch`), `LowStockVariants.php`.

**Events/** — `ProductPublished`, `ProductUnpublished`, `ProductPriceChanged`, `StockAdjusted`, `StockLow` (eşiğin altına **inişte** bir kez), `StockDepleted`, `ProductBackInStock` (0 → pozitif; Faz 9 dinler), `ReviewSubmitted` (Faz 12 admin bildirimi), `ReviewApproved`, `CategoryChanged`.

**Listeners/** — `RefreshProductAggregatesOnStockChange`, `RefreshProductAggregatesOnPriceChange`, `RecalculateRatingOnReviewModerated`, `FlushCategoryTreeCache`.

**Validation/** — `CategoryRules`, `BrandRules`, `AttributeRules`, `ProductRules`, `VariantRules`, `ReviewRules` (Filament formları, FormRequest'ler ve içe aktarma aynı kural kaynağını kullanır); `Rules/UniqueTranslatableSlug.php`, `Rules/AllowedVatRate.php`, `Rules/AllowedVideoUrl.php`, `Rules/Ean13.php`.

**Support/** — `SlugGenerator.php` (Türkçe karakter dönüşümü `ç→c, ğ→g, ı→i, İ→i, ö→o, ş→s, ü→u`, benzersizlik için `-2` soneki, ayrılmış kelimeler listesi), `SearchTextBuilder.php`.

**Exceptions/** — `InsufficientStockException`, `CatalogRuleViolation` (`cannotDeleteLastVariant()`, `categoryHasChildren()`, `circularCategoryMove()`, `tooManyCombinations()`, `attributeInUseAsOption()`).

**Shared (Faz 4'te eklenir)** — `app/Domain/Shared/Casts/MoneyCast.php` (int kuruş ↔ `Money`, para birimi `store()->currency()`), `app/Support/Html/HtmlSanitizer.php` (`symfony/html-sanitizer` sarmalayıcı; izinli: `p, br, strong, em, u, ul, ol, li, h2, h3, h4, a[href,https], blockquote`; `img` kapalı veya yalnızca kendi medya alan adımız), `app/Filament/Forms/Components/TranslatableInput.php` (dil sekmeli alan üretici), `app/Filament/Forms/Components/MoneyInput.php` (TL girişi "1.299,90" → `Money::parse()` → kuruş; gösterimde ters çevirim, float yok).

### 5.2 Ayarlar
- `app/Settings/CatalogSettings.php`, `database/settings/2026_xx_xx_000003_create_catalog_settings.php`
- `app/Filament/Clusters/Settings/Pages/ManageCatalogSettings.php`

### 5.3 Policy (`app/Policies/Catalog/`)
`CategoryPolicy`, `BrandPolicy`, `AttributePolicy`, `ProductPolicy` (+ `publish`, `viewCost`), `ProductVariantPolicy` (+ `adjustStock`), `StockMovementPolicy` (yalnızca `viewAny`/`view`), `BadgePolicy`, `ProductReviewPolicy` (+ `moderate`). Kayıt: `app/Providers/CatalogServiceProvider.php` (`Gate::policy`, olay dinleyicileri, `Relation::enforceMorphMap` takma adları: `product`, `product_variant`, `category`, `brand`).

### 5.4 Filament (`app/Filament/Resources/Catalog/…`, grup `NavigationGroup::Catalog`)
| Kaynak | İçerik |
|---|---|
| `Categories/CategoryResource.php` (+ `Pages/`, `Schemas/CategoryForm.php`, `Tables/CategoriesTable.php`) | Girintili ağaç tablosu (`_lft` sırası, derinliğe göre girinti), ebeveyn seçici, kardeşler arası yukarı/aşağı taşıma eylemi, filtre özellikleri seçimi, görsel/banner, SEO sekmesi. Sürükle-bırak ağaç eklentisi (`solution-forest/filament-tree`) isteğe bağlı — Filament 5 desteği **doğrulanacak** |
| `Brands/BrandResource.php` | Basit CRUD, logo |
| `Attributes/AttributeResource.php` + `RelationManagers/ValuesRelationManager.php` | Tip seçimi, değerler (sürükle sırala, swatch) |
| `Products/ProductResource.php` + `Pages/{List,Create,Edit}Products.php`, `Schemas/ProductForm.php`, `Tables/ProductsTable.php` | Sekmeler: Genel (ad, slug, açıklamalar — dil sekmeli), Medya (galeri, video), Fiyat & Stok (varyantsızken varsayılan varyantın alanları), Organizasyon (kategoriler, ana kategori, marka, rozetler), Özellikler (tipine göre dinamik alanlar), İlişkili ürünler, SEO, Yayın (durum, yayın tarihi). Tablo: görsel, ad, SKU, fiyat aralığı, stok, durum rozeti, kategori; filtreler: durum, kategori (alt ağaç dahil), marka, stokta/tükendi/düşük, indirimde; toplu eylemler: yayınla, arşivle, kategoriye ekle, rozet ekle (hepsi Action) |
| `Products/RelationManagers/VariantsRelationManager.php` | Varyant tablosu, "Varyant oluştur" eylemi (eksen + değer seçimi → `GenerateVariantsAction`), satır içi fiyat/stok düzenleme, "Stok düzelt" modalı |
| `Products/RelationManagers/StockMovementsRelationManager.php` | Salt okunur hareket geçmişi |
| `Products/RelationManagers/ReviewsRelationManager.php` | Ürünün yorumları |
| `Badges/BadgeResource.php` | Rozet tanımları |
| `Reviews/ProductReviewResource.php` | Moderasyon kuyruğu (varsayılan filtre: bekleyen), onayla/reddet/yanıtla, toplu onay; navigasyon rozetinde bekleyen sayısı |
| `StockMovements/StockMovementResource.php` | Salt okunur global hareket listesi, filtre: tür, tarih, kullanıcı |
| `app/Filament/Imports/ProductImporter.php`, `app/Filament/Exports/ProductExporter.php` | `resolveRecord`/kaydetme adımı `ImportProductRowAction`'a devredilir (**Importer kancalarının adı doğrulanacak**) |
| `app/Filament/Widgets/LowStockWidget.php` | Dashboard tablo widget'ı (`LowStockVariants` sorgusu), `ManageCatalog` |
| `app/Filament/Widgets/CatalogOverviewWidget.php` | Yayındaki ürün, taslak, tükenen, bekleyen yorum sayıları |

### 5.5 HTTP
- `app/Http/Requests/Catalog/StoreProductReviewRequest.php` — mağaza yorum formu (rota Faz 5'te; rules → `ReviewRules`). Bu fazda Action ve FormRequest testlerle doğrulanır.

### 5.6 Veritabanı
- Migration'lar (sıra önemli): `create_categories_table`, `create_brands_table`, `create_attributes_table`, `create_attribute_values_table`, `create_category_attribute_table`, `create_products_table`, `create_category_product_table`, `create_product_attribute_values_table`, `create_product_option_attributes_table`, `create_product_variants_table`, `create_product_variant_attribute_value_table`, `create_stock_movements_table`, `create_variant_price_history_table`, `create_product_relations_table`, `create_badges_tables`, `create_product_reviews_table`, Filament `imports`/`exports`/`failed_import_rows` tabloları (**komut adı doğrulanacak**).
- Factory'ler (`database/factories/Catalog/`): `CategoryFactory`, `BrandFactory`, `AttributeFactory` (+ `select()`, `number()`, `variantOption()` state), `AttributeValueFactory`, `ProductFactory` (+ `published()`, `draft()`, `scheduled()`, `archived()`, `withVariants(int)`, `onSale()`, `outOfStock()`, `singlePiece()`), `ProductVariantFactory`, `ProductReviewFactory` (+ `pending()`, `approved()`), `BadgeFactory`.
- Seeder'lar: `CatalogAttributesSeeder` (tesbih özellikleri — **üretimde de çalışabilir**, idempotent, `code` ile), `BadgesSeeder` (idempotent), `DemoCatalogSeeder` (yalnızca local/demo: §4.5 kategorileri ve örnek ürünler; görseller `database/seeders/assets/` içindeki birkaç lisanssız örnek veya yer tutucu).
- `routes/console.php`: `Schedule::command('catalog:refresh-scheduled')->everyFiveMinutes()->withoutOverlapping()`; komut `app/Console/Commands/RefreshScheduledCatalogCommand.php`.

---

## 6. Uygulama adımları

> Her adım bir oturumluk. Her adım sonunda `composer check` yeşil + CHANGELOG notu. Önce domain (Action + test), sonra Filament ekranı.

### A. Temel
- [ ] **A1.** Paketleri doğrula/kur: `kalnoy/nestedset` (Laravel 13 uyumu; değilse adjacency-list yedeği), `symfony/html-sanitizer`. DECISIONS.md'ye **K-016…K-020** (§10 sonu) ekle; ARCHITECTURE.md "Veri modeli" bölümünü bu plandaki şemayla güncelle (ARCHITECTURE.md bunu Faz 4 başında istiyor).
- [ ] **A2.** Ortak altyapı: `MoneyCast`, `HtmlSanitizer`, `SlugGenerator` (+ birim testleri: Türkçe karakterler, `İstanbul Oltu` → `istanbul-oltu`, benzersizlik soneki), `UniqueTranslatableSlug`, `AllowedVatRate`, `AllowedVideoUrl`, `Ean13` kuralları.
- [ ] **A3.** `CatalogSettings` + settings migration; `CatalogServiceProvider` iskeleti (policy kayıtları, morph map); `Permissions` güncellemesi kararlaştırıldıysa (§10-1) enum + seeder + `RolesTest`.

### B. Kategoriler ve markalar
- [ ] **B1.** `categories` migration + `Category` modeli (nested set, çeviri, medya koleksiyonları `image`/`banner`, dönüşümler `thumb` 200px / `card` 600px WebP) + factory + Create/Update/Move/Delete Action'ları + testler (döngüsel taşıma engeli, alt ağaç sorgusu, slug benzersizliği).
- [ ] **B2.** `CategoryTree` sorgusu (önbellek + `CategoryChanged` ile geçersiz kılma) + `CategoryResource` (girintili tablo, taşıma eylemleri, SEO sekmesi) + `CategoryPolicy` + panel testleri.
- [ ] **B3.** `brands` migration + `Brand` + Action'lar + `BrandResource` + `BrandPolicy` + testler.

### C. Çeviri ve form bileşenleri
- [ ] **C1.** `TranslatableInput` (yalnızca `store()->locales()` kadar sekme; varsayılan dil zorunlu, sekme başlığında eksik çeviri uyarısı) ve `MoneyInput`. Filament formuna veri doldururken `getTranslations()` kullanılır (Filament'in `HasTranslations` modellerinde `attributesToArray` davranışı **doğrulanacak**). Alternatif olarak çeviri eklentisi Filament 5 ile çalışıyorsa karşılaştır, kararı K-019'a yaz.

### D. Özellikler
- [ ] **D1.** `attributes`, `attribute_values`, `category_attribute` migration'ları + modeller + `AttributeType` + Action'lar + testler (tip değişimi kısıtları, varyant ekseni yalnızca `select`).
- [ ] **D2.** `AttributeResource` + `ValuesRelationManager` + `AttributePolicy`; `CatalogAttributesSeeder` (tesbih özellikleri, idempotent).

### E. Ürün çekirdeği
- [ ] **E1.** `products`, `category_product`, `product_variants`, `stock_movements`, `variant_price_history` migration'ları; `Product`, `ProductVariant`, `StockMovement`, `VariantPriceHistory` modelleri; `ProductStatus`, `StockMovementType` enum'ları; factory'ler.
- [ ] **E2.** `VariantPrice` VO + `PriceResolver` + birim testleri (indirim aralığı içinde/dışında, KDV dahil/hariç, indirim yüzdesi yuvarlaması).
- [ ] **E3.** `ProductData`/`VariantData` + `ProductRules`/`VariantRules` + `CreateProductAction` (varsayılan varyant, kategori senkronu, `initial` stok hareketi, fiyat geçmişi ilk kaydı, açıklama temizleme — hepsi tek transaction) + `UpdateProductAction` + `RefreshProductAggregatesAction` + `SearchTextBuilder` + testler.
- [ ] **E4.** Durum Action'ları: `Publish`/`Unpublish`/`Archive`/`Duplicate`/`Delete` + `Product::scopePublished()` + `ProcessScheduledCatalogChangesAction` ve `catalog:refresh-scheduled` komutu + zamanlama + testler (`travelTo` ile zamanlanmış yayın ve indirim başlangıcı).

### F. Stok
- [ ] **F1.** `RecordStockMovementAction` (satır kilidi, `quantity_after`, backorder kuralı, `InsufficientStockException`), `AdjustStockAction`, `SetStockLevelAction`; olaylar `StockAdjusted`, `StockLow`, `StockDepleted`, `ProductBackInStock`; dinleyici `RefreshProductAggregatesOnStockChange` + testler (eşzamanlılık testi: iki işlem aynı anda son stoğu düşürmeye çalışır → biri başarısız; MySQL test veritabanında — K-010).

### G. Ürün özellikleri ve varyantlar
- [ ] **G1.** `product_attribute_values`, `product_option_attributes`, `product_variant_attribute_value` migration'ları + `SyncProductAttributesAction` (tip ↔ kolon tutarlılığı) + testler.
- [ ] **G2.** `GenerateVariantsAction` (kartezyen çarpım, `option_signature`, var olanları atlama, sınır, SKU deseni) + `Create/Update/DeleteVariantAction` + `UpdateVariantPricingAction` (fiyat geçmişi + `ProductPriceChanged`) + testler.

### H. Ürün paneli
- [ ] **H1.** `ProductResource` formu (sekmeler, dinamik özellik alanları, varyantsız modda fiyat/stok alanları, `cost_price` yalnızca `viewCost`) + Create/Edit sayfalarında Action çağrısı + `ProductPolicy`.
- [ ] **H2.** `ProductsTable` (kolonlar, filtreler, toplu eylemler → Action) + `VariantsRelationManager` (varyant oluşturucu modal, satır içi düzenleme, stok düzelt modalı) + `StockMovementsRelationManager` + `StockMovementResource` + panel testleri.
- [ ] **H3.** Medya: `gallery` koleksiyonu (jpg/png/webp/avif, max 8 MB, en fazla 20 görsel, sıralanabilir), dönüşümler (`thumb` 300, `card` 600, `zoom` 1600; WebP; kuyrukta), alt metin (çeviri, `custom_properties`), varyant görseli seçimi (`media_id` yalnızca aynı ürünün medyası olabilir — kural + test).

### I. İlişkiler, rozetler, yorumlar
- [ ] **I1.** `product_relations`, `badges`, `badge_product` + Action'lar + ürün formundaki sekmeler + `BadgeResource` + `BadgesSeeder`.
- [ ] **I2.** `product_reviews` + `ReviewStatus` + `SubmitReviewAction` (düz metin, rating 1–5, ayar kontrolü) + `StoreProductReviewRequest` + moderasyon Action'ları + `RecalculateProductRatingAction` (yalnızca onaylılar) + `ProductReviewResource` + testler.

### J. Arama, sorgular, içe/dışa aktarma
- [ ] **J1.** `ProductQuery`, `FacetQuery`, `ProductSearchEngine` + `DatabaseProductSearch` (MySQL'de `MATCH ... AGAINST` boolean mod, diğer sürücülerde `LIKE`; girdi normalizasyonu, en az 2 karakter, sonuç sınırı) + testler ("kehribar" araması, SKU tam eşleşme, Türkçe "İ/ı" normalizasyonu, filtre birleşimi Malzeme=Damla Kehribar ∧ Boncuk sayısı=33).
- [ ] **J2.** Filament `ProductExporter` (CSV + XLSX; hücre değerleri `=`, `+`, `-`, `@` ile başlıyorsa `'` öneki — CSV enjeksiyonu) ve `ProductImporter` (CSV; satır başına `ImportProductRowAction`; boyut/satır sınırı; hatalı satırlar raporu). Kolon şeması §6 notu. Kuyrukta çalışır, bitince panel bildirimi.

### K. Dashboard ve kapanış
- [ ] **K1.** `LowStockWidget`, `CatalogOverviewWidget` dashboard'a; `ManageCatalogSettings` sayfası; Faz 3 E3'teki para birimi kilidini etkinleştir (ürün varsa `currency` ve `prices_include_vat` değiştirilemez).
- [ ] **K2.** `DemoCatalogSeeder` (§4.5) ve README'ye "demo katalog" komutu.
- [ ] **K3.** Mimari testleri, tam test paketi, `composer check`, güvenlik incelemesi; dokümanlar: ARCHITECTURE (şema + Catalog domain haritası), SECURITY (HTML temizleme, CSV enjeksiyonu, içe aktarma), DECISIONS, CHANGELOG, PLAN.md Faz 4 işaretleri.

> **İçe aktarma kolon şeması (J2):** `parent_sku`, `sku`, `barcode`, `status`, `name_tr`, `name_en`, `slug_tr`, `short_description_tr`, `description_tr`, `brand`, `categories` (`Tesbihler > Kehribar > Damla` ; çoklu `|`), `price` ("1299,90"), `sale_price`, `sale_starts_at`, `sale_ends_at`, `vat_rate`, `stock`, `track_stock`, `allow_backorder`, `weight_grams`, `attributes` (`material=damla-kehribar|bead_count=33|bead_size_mm=8`), `options` (varyant satırları için `bead_size_mm=10|tassel_color=bordo`). `parent_sku` dolu satırlar aynı ürünün varyantlarıdır. Görsel URL'leri ilk sürümde **desteklenmez** (SSRF riski — açık soru §10).

---

## 7. Test planı (Pest)

Konum: `tests/Unit/Domain/Catalog/*`, `tests/Feature/Catalog/*` (Action + sorgu), `tests/Feature/Admin/Catalog/*` (Filament), `tests/Arch/CatalogTest.php`.

### 7.1 Unit
- `VariantPrice`: indirim tarihleri içinde/dışında/sınırda (`sale_ends_at` anı dahil mi — kural netleştirilir: başlangıç dahil, bitiş hariç); `sale_price ≥ price` geçersiz; `discountPercent` (129,90 → 99,90 = %23, yuvarlama yarım yukarı); KDV dahil/hariç `net()`/`vat()` toplamı kuruş kaybetmeden brüte eşit.
- `MoneyCast`: int ↔ `Money` gidiş-dönüş; `null` desteği.
- `MoneyInput` çözümleme: "1.299,90", "1299.90", "1299" → 129990; "12,999" (3 ondalık) yuvarlama; negatif ve harf reddi.
- `SlugGenerator`: Türkçe karakterler, art arda tire, ayrılmış kelimeler (`admin`, `yonetim`, `sepet`, `odeme`, `hesabim`, `api`).
- `HtmlSanitizer`: `<script>`, `onerror=`, `javascript:` bağlantısı, `style` temizlenir; izinli etiketler korunur.
- `SearchTextBuilder`: "İmameli Oltu" → "imameli oltu"; tüm diller ve SKU'lar dahil.
- `GenerateVariantsAction` kombinasyon hesabı (2×3 = 6), sınır aşımı → `tooManyCombinations`.
- Enum'lar: her case için `label()`.

### 7.2 Feature — domain
- **Kategori:** 3 seviye ağaç oluşturma; `MoveCategoryAction` ile alt kategoriyi kendi torununa taşıma → exception; alt kategorisi olan kategori silinemez; aynı dilde aynı slug → doğrulama hatası, farklı dilde serbest.
- **Ürün oluşturma:** varyantsız ürün → tam 1 varsayılan varyant, `initial` stok hareketi, fiyat geçmişi kaydı, `min_price = max_price`, `primary_category_id` pivotta.
- **Yayın:** taslak ürün `published()` scope'unda yok; gelecek `published_at` ile yayında ama görünmez, `travelTo` sonrası görünür; yayın kontrol listesi eksikse `PublishProductAction` reddeder.
- **Fiyat:** fiyat güncellemesi `variant_price_history`'ye yazar ve `ProductPriceChanged` yayınlar; aynı fiyatla güncelleme geçmiş satırı **oluşturmaz**; zamanlanmış komut indirim başlayınca `min_price`'ı düşürür ve geçmiş satırı ekler.
- **Stok:** `+5` / `−2` hareketleri `quantity_after`'ı doğru hesaplar; backorder kapalıyken stoktan fazla düşüm → `InsufficientStockException`, stok değişmez; backorder açıkken eksiye düşer; eşik 3 iken 4 → 2 düşüşte `StockLow` **bir kez**, 2 → 1'de tekrar yayınlanmaz; 0 → 3'te `ProductBackInStock`; `track_stock=false` varyant her zaman stokta; `StockMovement` güncelleme/silme denemesi exception.
- **Eşzamanlılık:** son 1 adet için iki paralel düşüm (iki DB bağlantısı veya `lockForUpdate` davranış testi) → yalnızca biri başarılı.
- **Varyant:** aynı `option_signature` ikinci kez oluşturulamaz; son aktif varyant silinemez; varyant görseli başka ürünün medyası olamaz; tek varyantlı ürüne eksen eklenince varsayılan varyant ilk kombinasyona dönüştürülür (veya pasifleşir — kural adımda netleşir).
- **Özellik:** varyant ekseni olarak kullanılan özellik silinemez; `number` tipine metin değeri reddedilir; filtre sorgusu "Malzeme = Damla Kehribar ∧ Boncuk sayısı = 33" doğru ürünleri döner; `FacetQuery` sayıları doğru.
- **Yorum:** `reviews_require_approval=true` → `pending`, puan ortalamasını etkilemez; onay sonrası `rating_average` güncellenir (4 ve 5 → 450); HTML içeren gövde düz metne indirgenir; `rating=6` reddedilir; `reviews_enabled=false` → Action reddeder.
- **Arama:** "kehribar" ad eşleşmesi, tam SKU eşleşmesi önce, taslak ürün sonuçta yok.
- **İçe aktarma:** geçerli CSV → ürün + varyantlar + stok `import` hareketi; aynı SKU ile tekrar → güncelleme (çift kayıt yok); hatalı fiyat satırı reddedilir, diğer satırlar işlenir; dışa aktarmada `=HYPERLINK(...)` ile başlayan ad `'` önekli.
- **Para birimi kilidi:** ürün varken `CommerceSettings::currency` değişimi panelden reddedilir.

### 7.3 Feature — Filament / yetki
- Editör (ManageCatalog) ürün oluşturur, düzenler, yayınlar; Destek rolü ürün listesine erişemez (403) — §10-1 kararına göre `ViewCatalog` eklenirse yalnızca listeleme yapabilir, düzenleme 403.
- `cost_price` alanı Editör formunda yok (`viewCost` yalnızca `ViewReports`); manipüle edilmiş istekle gönderilse bile kaydedilmez (`dehydrated` kontrolü).
- **IDOR:** `VariantsRelationManager` üzerinden başka ürünün varyantı düzenlenemez (kayıt ürün kapsamında sorgulanır); stok hareketi kaynağında oluştur/düzenle/sil rotası yok.
- Ürün oluşturma formu → Action çağrılır (mock/spy ile doğrulama) ve kayıt + varsayılan varyant oluşur.
- Toplu "Yayınla" eylemi kontrol listesini geçemeyen ürünleri atlar ve bildirimde sayısını gösterir.
- SVG ve 9 MB görsel yüklemesi reddedilir.
- Yorum moderasyonu: bekleyenler varsayılan filtrede; toplu onay; yazar e-postası tabloda görünmez.
- `LowStockWidget` yalnızca eşik altı varyantları listeler; Destek rolüne görünmez.

### 7.4 Mimari
- `App\Domain\Catalog` → `Filament`, `Livewire`, `Illuminate\Http` kullanmaz.
- `App\Filament\Resources\Catalog` → `Illuminate\Support\Facades\DB` kullanmaz; modellerde doğrudan `->update(`/`::create(` yerine Action (kod incelemesiyle + mümkünse arch kuralı).
- Fiyat kolonları: `products`/`product_variants` şemasında `float`/`double` kolon yok (şema testi).
- `stock_quantity` yalnızca `RecordStockMovementAction` içinde yazılır (arch/grep testi).

---

## 8. Güvenlik notları

**Yetki (mevcut enum'larla):**

| İşlem | Yetki | Roller |
|---|---|---|
| Kategori, marka, özellik, ürün, varyant, rozet CRUD; stok düzeltme; içe/dışa aktarma; katalog ayarları | `ManageCatalog` | Süper Admin, Admin, Editör |
| Yorum moderasyonu | `ManageCatalog` (öneri: yeni `ModerateReviews` → Editör + Destek) | |
| Maliyet fiyatını görme (`viewCost`) | `ViewReports` | Süper Admin, Admin |
| Katalog ayarları sayfası | `ManageSettings` **veya** `ManageCatalog` (açık soru) | |
| Ürünleri salt okunur görme (Destek için) | öneri: yeni `ViewCatalog` | Destek |

- Yeni yetki eklenirse yalnızca `Permissions` enum'una case + `Roles::permissions()` güncellemesi + seeder yeniden çalıştırma; Policy'ler enum değerini kullanır (`$user->can(Permissions::ManageCatalog->value)`), string sabit yazılmaz.
- `Gate::before` nedeniyle Süper Admin her Policy yeteneğini geçer; **"son varyant silinemez", "döngüsel kategori", "stok eksiye düşemez", "stok hareketi değiştirilemez"** gibi kurallar Policy'de değil Action/Model düzeyinde uygulanır.
- **IDOR:** İlişki yöneticileri ve özel eylemler kayıtları her zaman ebeveyn kapsamında bulur (`$product->variants()->findOrFail($id)`); varyant `media_id`'si aynı ürünün medyası olmalı; ilişkili ürün/rozet ID'leri var olan kayıtlar olarak doğrulanır (`exists`).
- **Toplu atama:** tüm modellerde açık `#[Fillable]`; türetilmiş alanlar (`min_price`, `max_price`, `in_stock`, `rating_average`, `reviews_count`, `search_text`, `stock_quantity`) **fillable değil**, yalnızca ilgili Action `forceFill` ile yazar.
- **Fiyat bütünlüğü:** Fiyat girişleri `Money::parse()` ile sunucuda kuruşa çevrilir, float yok; `sale_price < price`; `price > 0` (yayın için). Mağaza tarafı (Faz 5–6) fiyatı her zaman `VariantPrice`/`PriceResolver`'dan alır, istemciden gelen fiyat kullanılmaz.
- **XSS:** Açıklamalar kaydedilirken `HtmlSanitizer`'dan geçer ve tema tarafında yalnızca bu alanlar `{!! !!}` ile basılır; yorumlar düz metin (`strip_tags` + `{{ }}`); özellik değerleri ve rozet adları düz metin. `video_url` yalnızca izinli host'lar (youtube.com, youtu.be, vimeo.com) ve `https`; tema embed URL'sini kendisi üretir.
- **Dosya yükleme:** MIME + uzantı kontrolü (jpg, png, webp, avif), SVG kapalı, max 8 MB (medialibrary `max_file_size` 10 MB ile uyumlu), dosya adları medialibrary tarafından yeniden adlandırılır; EXIF konum verisi dönüşümlerde silinir (açık soru: orijinal dosyada da temizlensin mi).
- **İçe aktarma:** yalnızca `ManageCatalog`; dosya boyutu (ör. 5 MB) ve satır sınırı (ör. 5 000); her satır aynı doğrulama kurallarından geçer; uzak görsel URL'si indirilmez (SSRF). **Dışa aktarma:** CSV/Formula enjeksiyonuna karşı hücre öneki; maliyet kolonu yalnızca `ViewReports` olanlara.
- **Eşzamanlılık:** Stok yazımları `DB::transaction` + `lockForUpdate`; ürün toplamları (aggregates) transaction commit sonrası (`afterCommit`) yenilenir.
- **Görünürlük:** `published()` scope'u mağaza tarafındaki tüm sorguların varsayılanıdır; taslak/arşiv/zamanlanmış ürünler slug ile tahmin edilse bile 404 (Faz 5'te test edilir; route binding scope'lu yazılır — not ARCHITECTURE'a).
- **Yorum spam'i:** gönderim rate limit (Faz 14 tablosuna "yorum: 3/saat/IP" eklenir) ve Turnstile (Faz 14); bu fazda Action düzeyinde aynı müşteri/e-posta + ürün için tekrar gönderim engeli.
- **Denetim izi:** fiyat, stok, durum, kategori değişiklikleri aktivite kaydına; stok hareketlerinde `user_id`.
- **Kişisel veri:** `author_email` panelde maskeli, dışa aktarılmaz; Faz 9 KVKK silmede yorumlar anonimleştirilir.

---

## 9. Kabul kriterleri

1. Yönetici panelden sınırsız derinlikte kategori ağacı kurup sıralayabilir, taşıyabilir; döngüsel taşıma ve dolu kategori silme engellenir.
2. Marka, özellik (5 tip) ve özellik değerleri yönetilebilir; tesbih özellikleri seeder ile hazır gelir.
3. Varyantsız ürün (ör. tek parça "Damla Kehribar 33'lük") ve varyantlı ürün (ör. "Sıkma Kehribar Tesbih": 2 ölçü × 2 püskül rengi = 4 varyant) oluşturulabilir; her varyantın SKU, fiyat, indirim, stok ve görseli ayrıdır; aynı kombinasyon iki kez oluşturulamaz.
4. Tüm fiyatlar kuruş integer saklanır, panelde Türkçe biçimle ("1.299,90 ₺") girilir/gösterilir; KDV oranı yalnızca ayarlardaki oranlardan seçilir.
5. Her stok değişikliği değiştirilemez bir stok hareketi üretir; stok backorder kapalıyken eksiye düşmez; düşük stok ve stoğa dönüş olayları yayınlanır; düşük stok widget'ı dashboard'da görünür.
6. Her fiyat değişikliği ve indirim başlangıç/bitişi fiyat geçmişine yazılır (Faz 13 "son 30 gün en düşük fiyat" sorgusu için veri hazır).
7. Taslak / yayında / arşiv durumları ve zamanlanmış yayın çalışır; `published()` scope'u yalnızca zamanı gelmiş yayındaki ürünleri döner.
8. Ad, slug, açıklama ve SEO alanları dil başına girilebilir (bugün TR; `STORE_LOCALES=tr,en` ile EN sekmesi otomatik görünür); slug dil başına benzersizdir.
9. Açıklamalar kayıt sırasında temizlenir; XSS test vektörleri etkisizdir.
10. İlgili/çapraz/üst satış ilişkileri ve rozetler atanabilir.
11. Yorumlar moderasyondan geçer; yalnızca onaylı yorumlar puan ortalamasına katılır.
12. Ürünler CSV ile içe aktarılır (SKU'ya göre upsert, hatalı satır raporu) ve CSV/XLSX olarak dışa aktarılır; dışa aktarma formül enjeksiyonuna karşı korumalıdır.
13. Veritabanı araması ad, SKU ve özellik değerlerinde Türkçe karakter duyarlı biçimde çalışır; `ProductQuery` filtreleri (kategori alt ağacı, marka, özellik, fiyat aralığı) doğru sonuç verir.
14. Tüm katalog ekranları Policy ile korunur; §8 tablosu testlerle kanıtlıdır; Filament katmanı yalnızca Action çağırır.
15. `composer check` temiz, testler yeşil, güvenlik incelemesi kapalı; ARCHITECTURE.md ayrıntılı şema ile güncel.

---

## 10. Açık sorular / kullanıcıya sorulacak kararlar

1. **Yeni yetkiler:** Destek rolü ürünleri salt okunur görebilsin mi (`ViewCatalog`)? Yorum moderasyonu ayrı yetki olsun mu (`ModerateReviews` → Editör + Destek)? Öneri: ikisi de evet.
2. **Her ürünün en az bir varyantı olması (K-016):** Sepet/sipariş/stok tek modelden (varyant) yürür; panelde varyantsız ürün yine "tek form" gibi görünür. Onay?
3. **Çevrilebilir slug (K-018):** EN eklendiğinde `/en/products/amber-prayer-beads` gibi dile özel URL'ler istiyor musunuz? İstemiyorsanız slug tek dilli (düz `string`, unique index) yapılarak şema sadeleşir.
4. **Fiyatların KDV anlamı:** `prices_include_vat` ürün varken kilitlensin mi (öneri: evet), yoksa değiştirildiğinde tüm fiyatlar dönüştürülsün mü?
5. **Yayın kontrol listesi:** Yayınlamak için en az bir görsel zorunlu olsun mu? Açıklama zorunlu mu?
6. **Kategori silme:** İçinde ürün olan kategori silinirken ürünler başka kategoriye mi taşınsın, yoksa silme engellensin mi? (Öneri: engelle, önce taşı.)
7. **Yorum yapabilecekler:** Yalnızca satın almış müşteriler mi, tüm üyeler mi, misafirler de mi? (Faz 9 müşteri modelini etkiler.) Varsayılan: üyeler + onay zorunlu.
8. **İçe aktarmada görseller:** Görsel URL'lerinden indirme gerekli mi? Gerekirse yalnızca izinli alan adlarından, boyut/tip kontrolüyle ve kuyrukta (SSRF korumalı) yapılır — ayrı adım.
9. **Çoklu depo/mağaza stoku** ileride gerekir mi (ör. fiziksel dükkân + online)? Gerekirse `stock_locations` tablosu şimdiden düşünülebilir; öneri: şimdilik tek stok.
10. **Tesbihe özgü "tek parça / el yapımı" ürünler:** Her biri benzersiz olan ürünler için seri numarası veya sertifika numarası alanı istiyor musunuz (özellik olarak mı, ayrı kolon mu)?
11. **Kategori ağacı arayüzü:** Sürükle-bırak ağaç (üçüncü parti eklenti) mi, girintili tablo + taşı eylemleri (bağımlılıksız) mi? Öneri: ilk sürümde girintili tablo.
12. **Çeviri arayüzü:** Kendi `TranslatableInput` bileşenimiz (önerilen) mi, topluluk eklentisi mi?
13. **EXIF temizleme:** Ürün fotoğraflarının orijinal dosyalarında da konum/cihaz bilgisi silinsin mi?

### Önerilen karar kayıtları (DECISIONS.md)
- **K-016** Her ürünün en az bir varyantı vardır; fiyat, stok ve SKU varyantta yaşar; ürün tablosundaki fiyat/stok alanları türetilmiştir.
- **K-017** Filtre özellikleri ve varyant seçenekleri tek `attributes` modelinde birleşik (`is_variant_option` bayrağı).
- **K-018** Çevrilebilir slug JSON kolonda, dil başına benzersizlik uygulama kuralı + varsayılan dil için fonksiyonel index.
- **K-019** Filament çeviri formu: kendi `TranslatableInput` bileşenimiz (veya doğrulama sonrası eklenti).
- **K-020** Kategori ağacı: `kalnoy/nestedset` (uyumsuzsa adjacency list).
- **K-021** Stok yalnızca ekle-yaz hareket kaydıyla değişir (`RecordStockMovementAction`); fiyat değişiklikleri `variant_price_history`'de tutulur.
- **K-022** Zengin metin temizleme: `symfony/html-sanitizer` (SECURITY.md'deki "HTML Purifier" ifadesi güncellenir).
