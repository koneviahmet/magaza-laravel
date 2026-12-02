# Faz 11 — İçerik, SEO ve Pazarlama: Uygulama Planı

> **Durum:** Taslak plan · **Bağımlılıklar:** Faz 2 (ayarlar — `SeoSettings`, `GeneralSettings`; `spatie/laravel-translatable`; medya), Faz 3 (Filament), Faz 4 (katalog — ürün/kategori slug'ları, yorumlar), Faz 5 (tema, bölüm sistemi, layout `<head>`), Faz 13 (çerez onayı, İYS — analitik/pazarlama etiketleri ve bülten buna bağlıdır), Faz 14 (Turnstile, CSP).
> **Bağlantılı belgeler:** [PLAN.md](../PLAN.md) · [ARCHITECTURE.md](../ARCHITECTURE.md) · [THEMES.md](../THEMES.md) · [SECURITY.md](../SECURITY.md)
>
> ⚠️ **Hukuki not:** Bu plan hukuki tavsiye değildir. Çerez/izleme etiketleri, bülten izni ve iletişim formu aydınlatması ile ilgili "🔎 Doğrulanacak" maddeler hukukçu veya resmi kaynakla teyit edilmelidir.

---

## 1. Amaç ve kapsam

Mağazanın içerik yönetimi (sayfa, blog, menü, banner), arama motoru görünürlüğü (meta, yapılandırılmış veri, sitemap, yönlendirme), ürün beslemeleri ve **onaya bağlı** pazarlama etiketlerini site bazlı ve tema bağımsız şekilde sağlamak.

**Kapsamda:** Statik sayfalar, blog (kategori/etiket), menü yöneticisi, banner/slider, SEO meta katmanı, canonical, Open Graph/Twitter Card, `hreflang`, Schema.org JSON-LD, `sitemap.xml` + `robots.txt`, 301/410 yönlendirme yöneticisi ve otomatik slug geçmişi, Google Merchant + Meta katalog beslemesi, GA4/GTM/Meta Pixel (Consent Mode v2), bülten aboneliği, iletişim formu.

**Kapsam dışı:** Çerez bandının kendisi ve rıza kaydı (Faz 13 — bu faz yalnızca rıza durumunu *okur*), e-posta kampanya gönderimi (bülten gönderimi harici servise veya ileride), arama (Faz 4/15).

---

## 2. Paketler

| Paket | Karar | Gerekçe |
|---|---|---|
| `spatie/laravel-sitemap` | **Kullanılır** | Sitemap index + çoklu dosya, `hreflang` alternates, image extension; tarama (crawl) yerine **modelden üretim** kullanılacak |
| `spatie/schema-org` | **Kullanılır** | Tip güvenli JSON-LD üretimi (Product, Offer, BreadcrumbList, Organization, WebSite+SearchAction, Article, FAQPage); elle JSON yazma hatalarını önler |
| SEO meta paketleri (`artesaos/seotools`, `ralphjsmit/laravel-seo`) | **Kullanılmaz** | Kendi `SeoData` DTO + `SeoManager` yeterli ve tema/çok dil/`SeoSettings` ile tam uyumlu; paket bağımlılığı tema katmanına sızar |
| `stevebauman/purify` (HTML Purifier) | **Kullanılır** | SECURITY.md: `{!! !!}` yalnızca temizlenmiş zengin metinde; sayfa/blog içeriği kaydederken temizlenir |
| `spatie/laravel-honeypot` | **Kullanılır** | İletişim/bülten formları için hafif ilk savunma |
| `ryangjchandler/laravel-cloudflare-turnstile` | Faz 14 ile | İletişim formu bot koruması |
| `spatie/laravel-missing-page-redirector` | **Kullanılmaz** | Yönlendirmeleri config'den okur; bize DB tabanlı, panelden yönetilen, isabet sayaçlı yönetici gerek |
| `spatie/laravel-feed` | **Kullanılmaz** (RSS opsiyonel) | Merchant/Meta beslemeleri özel şemalı; `XMLWriter` ile akış (stream) halinde üretilecek |
| Filament RichEditor / Builder | (mevcut panel) | Sayfa içeriği blokları (metin, görsel, SSS, ürün listesi) |

---

## 3. Veri modeli

```
pages
  id, title (json/translatable), slug (json/translatable), body (json/translatable — temizlenmiş HTML
  veya Builder blokları), template (string: default, contact, faq, legal), is_system (bool — yasal
  sayfalar silinemez, Faz 13), status (draft, published, scheduled), published_at,
  parent_id (nullable), sort, timestamps, soft deletes
  unique(slug->tr) uygulama seviyesinde / generated column

posts
  id, title, slug, excerpt, body (translatable), author_id (users), post_category_id,
  status, published_at, reading_time (int), is_featured, timestamps, soft deletes
post_categories   id, name, slug (translatable), description, sort
tags              id, name, slug (translatable)
taggables         tag_id, taggable_type, taggable_id   (post + ileride ürün)

seo_meta (polimorfik — ürün, kategori, marka, sayfa, yazı)
  id, seoable_type, seoable_id, locale,
  meta_title, meta_description, canonical_url (nullable — yalnızca özel durum),
  robots (enum: index_follow, noindex_follow, noindex_nofollow),
  og_title, og_description, og_image_media_id, 
  schema_overrides (json, nullable), timestamps
  unique(seoable_type, seoable_id, locale)

slug_histories (otomatik 301 için)
  id, sluggable_type, sluggable_id, locale, old_slug, created_at
  unique(sluggable_type, locale, old_slug)

redirects
  id, source_path (normalize: başında /, sonda / yok, küçük harf, sorgu dizesi hariç),
  target (path veya tam URL), status_code (301, 302, 410), is_regex (bool, varsayılan false),
  hits (int), last_hit_at, is_active, notes, created_by, timestamps
  unique(source_path) where is_regex=false

menus        id, location (header, footer_1, footer_2, mobile, account), name, timestamps
menu_items
  id, menu_id, parent_id (nullable), label (translatable), 
  link_type (enum: url, page, category, product, brand, post, route),
  linkable_type/linkable_id (nullable), url (nullable), route_name (nullable),
  open_in_new_tab, icon, css_class, sort, is_active, mega_menu_config (json nullable)
  -- nested set değil, parent_id + sort (menüler küçük; kategori ağacı Faz 4'te nested set)

banners
  id, placement (enum/string: home_slider, home_banner_1, category_top, cart_side ...),
  title, subtitle, cta_label (translatable), link_type/link (menu_items ile aynı yapı),
  desktop_media_id, mobile_media_id, alt_text (translatable, zorunlu),
  starts_at, ends_at, sort, is_active, timestamps

newsletter_subscribers
  id, email (unique, normalize), customer_id (nullable), locale, source (footer, checkout, popup),
  status (pending, confirmed, unsubscribed), confirmation_token_hash, confirmed_at,
  unsubscribed_at, consent_record_id (Faz 13 — İYS izin kaydı), ip_hash, timestamps

contact_messages
  id, name, email, phone (nullable), subject, message, order_number (nullable),
  status (new, read, replied, spam), ip_hash, user_agent_hash, handled_by, timestamps
  -- KVKK: saklama süresi (öneri 2 yıl 🔎) sonrası job ile silinir

product_feeds
  id, channel (google_merchant, meta_catalog), token (feed URL'inde gizli parça, hash'li),
  filters (json: kategoriler, stokta olanlar, min fiyat), last_generated_at,
  item_count, file_path, is_active

marketing_settings (spatie settings grubu `marketing`)
  ga4_measurement_id, gtm_container_id, meta_pixel_id, 
  google_ads_conversion_id (nullable), consent_mode_v2 (bool, true),
  newsletter_double_opt_in (bool, true), contact_recipient_emails (list)
```

`SeoSettings`'e eklenecek alanlar (settings migration ile):
`organization_name`, `organization_logo`, `same_as` (sosyal profiller — `GeneralSettings::social_links`'ten türetilebilir), `default_robots`, `product_title_template` (`"%name% %brand% | %store%"`), `category_title_template`, `bing_site_verification`, `yandex_verification`, `sitemap_enabled`, `feed_enabled`, `trailing_slash` (false), `noindex_filtered_pages` (true).

---

## 4. SEO katmanı tasarımı

### 4.1 `SeoData` ve `SeoManager`
- `App\Support\Seo\SeoData` (readonly DTO): title, description, canonical, robots, og (type, image, url), twitter, alternates (`locale => url`), jsonLd (list<Schema\Type>), breadcrumbs.
- `SeoManager` (request scoped singleton): controller/Livewire sayfa bileşeni `seo()->for($product)` veya `seo()->set(...)`; çözüm sırası: **model `seo_meta` kaydı → tip şablonu (`product_title_template`) → `SeoSettings` varsayılanı**.
- Tema layout'u yalnızca `<x-seo::head />` Blade bileşenini çağırır; meta etiketlerini tema yazmaz → tüm temalarda tutarlı.
- Başlık uzunluğu (≈60) ve açıklama (≈155) için panelde karakter sayacı + Google önizleme kutusu (uyarı, engel değil).

### 4.2 Canonical ve dizinleme kuralları
| Sayfa | Canonical | Robots |
|---|---|---|
| Ürün | Ürünün birincil URL'i (varyant sorgu parametresi `?v=` canonical'a dahil edilmez) | index |
| Kategori sayfa 1 | `/kategori/slug` | index |
| Kategori sayfa N | Kendisi (`?sayfa=2`) — Google artık rel=prev/next kullanmıyor | index, follow |
| Filtre/sıralama (`?renk=`, `?sirala=`) | Filtresiz kategori | `noindex, follow` (`noindex_filtered_pages`) — seçilmiş "SEO dostu filtre sayfaları" ileride |
| Arama sonuçları | — | `noindex, follow` |
| Sepet, checkout, hesabım, misafir sipariş | — | `noindex, nofollow` + robots.txt Disallow |
| `allow_indexing = false` (geliştirme/staging) | — | Tüm sitede `noindex` + `X-Robots-Tag` başlığı + robots.txt `Disallow: /` |

- Canonical her zaman **mutlak**, `APP_URL` tabanlı, tek bir protokol/host (www kararı açık soru) ve sonda eğik çizgi kuralına uygun.
- Middleware `NormalizeUrl`: büyük harf → küçük, sondaki `/` → yok (301), `index.php` → kök (301).

### 4.3 `hreflang`
- Tek dil (TR) iken `hreflang` basılmaz. `store()->locales()` > 1 olduğunda: her çevrilmiş sayfa için `<link rel="alternate" hreflang="tr" ...>`, `en`, ve `x-default` (varsayılan dil).
- URL şeması: varsayılan dil önek **yok** (`/urun/kehribar-tesbih`), diğer diller önekli (`/en/product/amber-prayer-beads`) — çevrilmiş slug'larla. Çevirisi olmayan içerik için alternate basılmaz (boş sayfaya hreflang verilmez).
- Sitemap'te de `xhtml:link` alternates (spatie/laravel-sitemap `addAlternate`).

### 4.4 Schema.org (JSON-LD)
| Sayfa | Tipler | Not |
|---|---|---|
| Tüm sayfalar | `Organization` (veya `OnlineStore`), `WebSite` + `SearchAction` | Yalnızca ana sayfada da olabilir |
| Ürün | `Product` + `Offer`/`AggregateOffer` (varyant fiyat aralığı), `brand`, `sku`, `gtin`, `image[]`, `availability` (InStock/OutOfStock/PreOrder), `priceCurrency`, `priceValidUntil` (indirim bitişi), `shippingDetails`, `hasMerchantReturnPolicy` (Faz 13 iade süresi), `aggregateRating` + `review` (yalnızca **onaylı** gerçek yorumlar) | Fiyat `Money::toDecimal()`; KDV dahil fiyat |
| Kategori | `BreadcrumbList`, `ItemList` (opsiyonel) | |
| Blog yazısı | `BlogPosting`/`Article`, `author`, `datePublished`, `dateModified` | |
| SSS sayfası | `FAQPage` | Google zengin sonuç kısıtlamaları değişken — yine de geçerli işaretleme |
| İletişim | `LocalBusiness`/`Store` (fiziksel mağaza varsa) | |

- Builder'lar: `App\Support\Seo\Schema\{ProductSchema,BreadcrumbSchema,OrganizationSchema,ArticleSchema,FaqSchema}Builder`.
- JSON-LD `json_encode(JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)` ile basılır (`</script>` enjeksiyonu engeli).
- Sahte/elle girilmiş puan **asla** basılmaz (Google politikası + yanıltıcı ticari uygulama riski 🔎).

### 4.5 Sitemap ve robots.txt
- `GenerateSitemapAction` (kuyrukta, zamanlanmış her gece + içerik yayınlanınca debounce'lu): `sitemap.xml` (index) → `sitemap-products-{n}.xml` (≤ 10.000 URL/dosya; limit 50.000), `sitemap-categories.xml`, `sitemap-pages.xml`, `sitemap-posts.xml`, `sitemap-brands.xml`.
- Yalnızca yayında + `robots=index` + canonical'ı kendisi olan URL'ler; `lastmod` gerçek `updated_at`; ürün görselleri image extension ile.
- Dosyalar `public` diskinde site bazlı yol (`sitemaps/{store_code}/`) veya route ile servis (çok site için route önerilir: `/sitemap.xml` → `SitemapController` dosyayı okur).
- `robots.txt` dinamik route (`public/robots.txt` **silinir**): `allow_indexing` false ise `Disallow: /`; değilse sepet/checkout/hesap/arama/filtre parametreleri Disallow + `Sitemap:` satırı.
- Search Console'a ping kaldırıldı (Google ping uç noktası kullanımdan kalktı) — sitemap robots.txt ve Search Console üzerinden bildirilir.

### 4.6 Yönlendirme yöneticisi
- `HandleRedirects` middleware **yalnızca 404 olacak isteklerde** devreye girer (exception handler `NotFoundHttpException` → `RedirectResolver`) — her istekte DB sorgusu olmaz. Aktif yönlendirmeler `Cache::rememberForever('redirects:map')` (path → hedef) ve kayıtta temizlenir.
- Otomatik: ürün/kategori/sayfa/yazı slug'ı değişince `slug_histories` kaydı → eski URL 301 ile yeni URL'e. Silinen ürün → kategoriye 301 veya 410 (panelde seçim; öneri: kalıcı kaldırılan ürün 410, geçici stoksuz ürün 200 + "tükendi").
- Döngü ve zincir kontrolü: kayıtta hedef başka bir yönlendirmenin kaynağıysa uyarı + zinciri tek adıma indir; A→B→A reddedilir.
- Açık yönlendirme (open redirect) koruması: dış URL hedefleri yalnızca yetkili admin ve izin listesindeki hostlar; regex yönlendirmelerde ReDoS'a karşı desen uzunluk sınırı ve zaman aşımı (veya regex tamamen kapalı — açık soru).
- CSV içe aktarma (eski siteden taşıma için kritik — Faz 18).

### 4.7 Ürün beslemeleri
- `GenerateProductFeedAction` (kanal driver'ı: `GoogleMerchantFeed`, `MetaCatalogFeed`) — `XMLWriter` ile `chunkById(500)` akışı; bellek sabit.
- Alanlar: id (varyant SKU), item_group_id (ürün), title, description (HTML'siz), link, image_link + additional_image_link, availability, price (liste) + sale_price + sale_price_effective_date, brand, gtin/mpn, condition, google_product_category, product_type (kategori yolu), shipping (Faz 6 kargo kuralları), identifier_exists.
- Fiyatlar KDV dahil (TR için Merchant gereksinimi 🔎 Merchant Center belgesiyle doğrulanacak).
- URL: `/feeds/{channel}/{token}.xml` — token tahmin edilemez; rate limit; isteğe bağlı IP izin listesi.
- Zamanlama: 4 saatte bir; stok/fiyat değişince ilgili kanal "kirli" işaretlenir.

### 4.8 Analitik ve pazarlama etiketleri (onaya bağlı)
- **Hiçbir analitik/pazarlama betiği rıza olmadan yüklenmez** (Faz 13 çerez rehberi — 🔎 KVKK Çerez Uygulamaları Rehberi).
- `TrackingManager`: `marketing_settings` + Faz 13 `ConsentState` (necessary, analytics, marketing) okur; layout'a yalnızca izin verilen kategorinin betiklerini basar. GTM kullanılıyorsa Google **Consent Mode v2** varsayılanı `denied` ile başlatılır, rıza değişince `gtag('consent','update', …)`.
- E-ticaret olayları (GA4 `view_item`, `add_to_cart`, `begin_checkout`, `purchase`; Meta `ViewContent`, `AddToCart`, `Purchase`): sunucu tarafı `DataLayerBuilder` üretir, istemcide `dataLayer.push` — tutarlar `toDecimal()`; **kişisel veri (e-posta, telefon, ad) dataLayer'a konmaz**.
- `purchase` olayı sipariş başarı sayfasında **bir kez** (oturum bayrağı) tetiklenir; yenilemede tekrar etmez.
- Sunucu tarafı dönüşüm API'leri (Meta CAPI, GA4 Measurement Protocol) → ileride; kişisel veri yurt dışına aktarım boyutu nedeniyle 🔎 KVKK md. 9 değerlendirmesi gerekir.
- CSP (Faz 14): etiket betikleri için nonce; GTM'in eklediği betikler için izin listesi.

### 4.9 Bülten
- Abonelik = **ticari elektronik ileti izni** → Faz 13 `ConsentRecord` + İYS kaydı oluşturur. Bu faz formu, çift onay (double opt-in) akışını ve abonelik durumunu yönetir.
- Akış: e-posta + "ticari elektronik ileti almayı kabul ediyorum" (işaretsiz kutu, aydınlatma metni bağlantısı) → `pending` → onay e-postası (imzalı, 7 gün) → `confirmed` → `ConsentGranted` (Faz 13 İYS'ye iletir).
- Var olan e-posta için aynı yanıt (numaralandırma önlemi). Abonelikten çıkış: her e-postada tek tık bağlantı (imzalı token) + `List-Unsubscribe` başlığı (Faz 12).
- Gönderim (kampanya e-postası) bu fazda **yok**; abone listesi İYS uyumlu dışa aktarma veya ileride harici ESP entegrasyonu (açık soru).

### 4.10 İletişim formu
- Alanlar: ad, e-posta, telefon (opsiyonel), konu (seçim), sipariş no (opsiyonel), mesaj (≤ 5000), aydınlatma metni bağlantısı (onay kutusu değil — iletişim talebine yanıt için açık rıza gerekmeyebilir 🔎).
- Koruma: honeypot + zaman tuzağı (spatie/honeypot), Turnstile, rate limit 3/dk ve 10/gün/IP, bağlantı sayısı sezgisi → `spam` durumu.
- Kayıt DB'ye + `contact_recipient_emails`'e kuyruktan bildirim; yanıt `Reply-To` müşteri e-postası (From asla müşteri adresi değil — SPF/DMARC).
- Mesaj içeriği e-postada düz metin/escape'li (HTML enjeksiyonu yok).

### 4.11 Kampanya kural motoru ile etkileşim (Faz 10)
- **Fiyat tek kaynaktan:** Schema.org `Offer.price`, Merchant/Meta beslemesindeki `price`/`sale_price` ve GA4 olay tutarları Faz 10 `PriceResolver` (misafir/perakende grubu) + ürün sayfasında duyurulan satır kampanyalarından türetilir; sepet aşaması kuponlar ve kişiye özel indirimler **beslemeye ve yapılandırılmış veriye girmez** (yanıltıcı fiyat ve Merchant "fiyat uyuşmazlığı" reddi riski).
- `sale_price_effective_date` ve `priceValidUntil` kampanyanın `ends_at` değerinden.
- Kampanya rozetleri (`ProductPromotionBadge`) ve kampanya açıklama sayfaları Faz 11 içerik sayfası şablonu (`template=campaign`) ile; kampanya bittiğinde sayfa 410 değil "kampanya sona erdi" + kategoriye bağlantı (SEO değeri korunur).
- Banner'ın kampanyaya bağlanması (`link_type=promotion`) ve kampanya bitince banner'ın otomatik gizlenmesi.

---

## 5. Dosya listesi

### Domain — `app/Domain/Content/`
```
Models/Page.php, Post.php, PostCategory.php, Tag.php, Menu.php, MenuItem.php, Banner.php,
       Redirect.php, SlugHistory.php, SeoMeta.php, NewsletterSubscriber.php, ContactMessage.php,
       ProductFeed.php
Concerns/HasSeoMeta.php           (Product, Category, Brand, Page, Post kullanır)
Concerns/HasSlugHistory.php       (slug değişiminde kayıt)
Enums/PageStatus.php, MenuLocation.php, LinkType.php, BannerPlacement.php, RedirectStatus.php,
      RobotsDirective.php, NewsletterStatus.php, ContactMessageStatus.php, FeedChannel.php
Data/MenuTreeData.php, BannerData.php, SeoData.php (veya Support/Seo altında)
Actions/PublishPageAction.php, SavePageAction.php (Purify ile temizleme)
Actions/SavePostAction.php, PublishScheduledContentAction.php
Actions/SaveMenuAction.php, ReorderMenuItemsAction.php, ResolveMenuAction.php (cache'li ağaç + link çözümleme)
Actions/ResolveBannersAction.php  (yerleşim + tarih + aktif, cache'li)
Actions/CreateRedirectAction.php  (normalize + döngü/zincir kontrolü)
Actions/ResolveRedirectAction.php
Actions/ImportRedirectsAction.php (CSV)
Actions/RecordSlugChangeAction.php
Actions/GenerateSitemapAction.php
Actions/GenerateProductFeedAction.php
Actions/SubscribeToNewsletterAction.php, ConfirmNewsletterSubscriptionAction.php,
        UnsubscribeFromNewsletterAction.php
Actions/SubmitContactMessageAction.php, MarkContactMessageAsSpamAction.php
Feeds/Contracts/FeedChannel.php, Feeds/GoogleMerchantFeed.php, Feeds/MetaCatalogFeed.php
Events/PagePublished.php, PostPublished.php, SlugChanged.php, RedirectHit.php (örneklenmiş),
       NewsletterSubscribed.php, NewsletterConfirmed.php, NewsletterUnsubscribed.php,
       ContactMessageReceived.php, SitemapGenerated.php, FeedGenerated.php
Listeners/RegenerateSitemapDebounced.php, MarkFeedsDirty.php, FlushMenuCache.php
Jobs/GenerateSitemapJob.php, GenerateProductFeedJob.php, PurgeOldContactMessagesJob.php,
     PurgeUnconfirmedSubscribersJob.php (30 gün)
```

### Support — `app/Support/`
```
Seo/SeoManager.php, Seo/SeoData.php, Seo/SeoResolver.php (model → SeoData),
Seo/Schema/*Builder.php, Seo/HreflangGenerator.php, Seo/CanonicalUrl.php
Tracking/TrackingManager.php, Tracking/DataLayerBuilder.php, Tracking/Events/*.php
View/Components/Seo/Head.php        (<x-seo::head />)
View/Components/Tracking/Scripts.php (<x-tracking::scripts />)
Http/Middleware/NormalizeUrl.php, AddRobotsHeader.php
```

### HTTP
```
Controllers/Content/PageController.php, PostController.php, PostCategoryController.php,
            TagController.php, SitemapController.php, RobotsController.php,
            FeedController.php, NewsletterConfirmController.php, NewsletterUnsubscribeController.php
Requests/Content/{NewsletterSubscribe,ContactMessage}Request.php
Exceptions handler: NotFound → RedirectResolver
```

### Policies
```
PagePolicy.php (is_system sayfa silinemez), PostPolicy.php, MenuPolicy.php, BannerPolicy.php,
RedirectPolicy.php, NewsletterSubscriberPolicy.php (ViewCustomers), ContactMessagePolicy.php (Support rolü),
ProductFeedPolicy.php  — hepsi Permissions::ManageContent (+ ilgili)
```

### Notifications
```
NewsletterConfirmationNotification.php
NewContactMessageAdminNotification.php
ContactMessageAutoReply.php (opsiyonel)
FeedGenerationFailedAdminNotification.php
```

### Livewire — `app/Livewire/Content/`
```
NewsletterForm.php, ContactForm.php, BlogIndex.php (filtre/sayfalama), 
MegaMenu.php (gerekirse; çoğunlukla Blade + Alpine yeter)
```
Tema bölümleri (Faz 5): `sections/banner-slider`, `sections/banner-grid`, `sections/rich-text`, `sections/newsletter`, `sections/blog-latest`.

### Filament — `app/Filament/Resources/`
```
PageResource.php (Builder blokları, SEO sekmesi, önizleme, zamanlama)
PostResource.php + PostCategoryResource.php + TagResource.php
MenuResource.php (sürükle-bırak ağaç — Filament nested/tree eklentisi değerlendirilecek veya özel sayfa)
BannerResource.php (masaüstü/mobil görsel, yerleşim, tarih, önizleme)
RedirectResource.php (CSV içe aktarma, isabet sayısı, test et aksiyonu)
NewsletterSubscriberResource.php (salt okunur + dışa aktarma; silme → Faz 13 rıza geri çekme)
ContactMessageResource.php (gelen kutusu, durum, spam)
ProductFeedResource.php (kanal, filtre, URL kopyala, şimdi üret)
Pages/MarketingSettingsPage.php, Pages/SeoSettingsPage.php (genişletilmiş alanlar)
Forms/Components/SeoFields.php (ürün/kategori/sayfa formlarına eklenen SEO sekmesi + SERP önizleme)
```

---

## 6. Sıralı uygulama adımları

### 6.1 Temel ve SEO altyapısı
- [ ] `composer require spatie/laravel-sitemap spatie/schema-org stevebauman/purify spatie/laravel-honeypot`
- [ ] Purify yapılandırması (izinli etiketler: p, h2–h4, ul/ol/li, a[href|rel|target], strong, em, img[src|alt|width|height], blockquote, table; `rel="noopener"` zorunlu)
- [ ] `SeoSettings` genişletme + settings migration; `MarketingSettings` grubu
- [ ] `seo_meta`, `slug_histories` migration'ları; `HasSeoMeta`, `HasSlugHistory` trait'leri; Faz 4 modellerine uygula
- [ ] `SeoData`, `SeoManager`, `SeoResolver`, `<x-seo::head />`; `sade` ve `zarif` layout'larına bağla
- [ ] Canonical kuralları + `NormalizeUrl` + `AddRobotsHeader` middleware'leri
- [ ] Schema builder'ları (Organization, WebSite, Product, Breadcrumb)
- [ ] `HreflangGenerator` (tek dilde pasif)

### 6.2 İçerik
- [ ] `pages`, `posts`, `post_categories`, `tags`, `taggables` migration + modeller
- [ ] Sayfa/blog Action'ları, Purify ile kayıt, zamanlanmış yayın job'ı
- [ ] Önyüz rotaları: `/sayfa/{slug}` (veya kök slug — açık soru), `/blog`, `/blog/{slug}`, `/blog/kategori/{slug}`, `/blog/etiket/{slug}`
- [ ] Sistem sayfaları seeder'ı: Hakkımızda, İletişim, SSS (+ Faz 13 yasal sayfalar `is_system`)
- [ ] Article/FAQ schema

### 6.3 Menü ve banner
- [ ] `menus`, `menu_items`, `banners` migration + modeller
- [ ] `ResolveMenuAction` (cache, link çözümleme, yayında olmayan hedefi gizle) + Blade bileşeni `<x-menu location="header" />`
- [ ] Mega menü yapılandırması (kategori ağacından otomatik sütunlar seçeneği)
- [ ] `ResolveBannersAction` + tema bölümleri (slider: ilk görsel `fetchpriority="high"`, diğerleri lazy — LCP)
- [ ] Filament `MenuResource`, `BannerResource`

### 6.4 Yönlendirme
- [ ] `redirects` migration + `CreateRedirectAction` (normalize, döngü/zincir)
- [ ] 404 handler entegrasyonu + cache haritası + örneklenmiş isabet sayacı (Redis `INCR`, saatlik DB'ye yaz)
- [ ] Slug değişiminde otomatik 301
- [ ] CSV içe aktarma, `RedirectResource`

### 6.5 Sitemap ve robots
- [ ] `GenerateSitemapAction` + job + zamanlama + debounce'lu dinleyici
- [ ] `SitemapController`, `RobotsController`; `public/robots.txt` kaldır
- [ ] `allow_indexing=false` senaryosu uçtan uca

### 6.6 Beslemeler
- [ ] `product_feeds` migration, `FeedChannel` sözleşmesi, Google + Meta driver'ları
- [ ] `FeedController` (token, rate limit, `Content-Type: application/xml`)
- [ ] Zamanlama + "kirli" işaretleme

### 6.7 Analitik
- [ ] `TrackingManager` + Faz 13 `ConsentState` arayüzüne bağlanma (Faz 13 hazır değilse "hiç rıza yok" varsayılanı)
- [ ] `DataLayerBuilder` + e-ticaret olayları (ürün, sepet, checkout, purchase)
- [ ] Consent Mode v2 varsayılanları
- [ ] `MarketingSettingsPage`

### 6.8 Bülten ve iletişim
- [ ] `newsletter_subscribers`, `contact_messages` migration + Action'lar
- [ ] Çift onay akışı + Faz 13 `ConsentRecord`/İYS olayları
- [ ] `ContactForm` + honeypot + Turnstile + rate limit + admin bildirimi
- [ ] Saklama süresi temizlik job'ları

### 6.9 Kapanış
- [ ] Pest testleri, Pint, Larastan
- [ ] Google Rich Results Test ve Schema.org doğrulayıcı ile manuel kontrol (örnek ürün/kategori/blog)
- [ ] Lighthouse SEO ≥ 95 (mobil)
- [ ] Güvenlik incelemesi
- [ ] ARCHITECTURE.md (içerik veri modeli), THEMES.md (`<x-seo::head />`, `<x-tracking::scripts />`, menü/banner bileşenleri), SECURITY.md, DECISIONS.md (SEO paket kararı), CHANGELOG, PLAN

---

## 7. Pest test planı

**Unit**
- `SeoResolver`: model meta → şablon → varsayılan sırası; başlık şablonu yer tutucuları.
- `CanonicalUrl`: filtre/sıralama parametrelerini atar, sayfa parametresini korur, mutlak URL üretir.
- `HreflangGenerator`: tek dilde boş; çok dilde yalnızca çevrilmiş diller + `x-default`.
- Schema builder'ları: `Product` çıktısında fiyat `"1299.90"`, stok yoksa `OutOfStock`, yorum yoksa `aggregateRating` yok; JSON-LD `</script>` içeren ürün adında kaçışlı.
- `CreateRedirectAction`: normalize (büyük harf, sonda `/`, sorgu dizesi), A→B→A reddi, zincir kısaltma.
- Purify: `<script>`, `onerror=`, `javascript:` bağlantıları temizlenir; izinli etiketler korunur.
- `DataLayerBuilder`: tutarlar ondalık metin, kişisel veri alanı yok.

**Feature**
- Ürün sayfası `<head>`: title, description, canonical, og:*, JSON-LD mevcut; `allow_indexing=false` iken `noindex` + `X-Robots-Tag`.
- Filtreli kategori `noindex, follow`; sepet/checkout `noindex, nofollow`.
- Slug değişimi → eski URL 301 yeni URL'e; silinen ürün 410 ayarıyla 410.
- Panelden eklenen yönlendirme çalışır; cache temizlenir; olmayan sayfada DB sorgusu yalnızca cache kaçırmada.
- Dış hedefli yönlendirme izin listesi dışında reddedilir (open redirect).
- `/robots.txt`: indeksleme kapalı/açık iki varyant; `Sitemap:` satırı.
- `/sitemap.xml`: index geçerli XML; taslak/noindex ürünler yok; 10.001 ürünle iki dosyaya bölünür (factory + chunk; yavaşsa `@group slow`).
- Besleme: geçersiz token 404; geçerli token XML şemasına uygun (Merchant zorunlu alanlar); stokta olmayan filtre çalışır.
- Analitik: rıza yokken GA4/Pixel betikleri HTML'de **yok**; analitik rızasıyla GA4 var, Pixel yok; pazarlama rızasıyla Pixel var. `purchase` olayı yenilemede tekrar basılmaz.
- Bülten: çift onay öncesi `pending`; onay bağlantısı süreli/imzalı; tekrar abonelikte aynı yanıt; çıkış bağlantısı çalışır ve Faz 13 rıza geri çekme olayı tetiklenir.
- İletişim: honeypot dolu → sessizce reddedilir; 4. gönderim 429; admin bildirimi kuyrukta (`Notification::fake`); mesaj içindeki HTML e-postada escape'li.
- Menü: yayında olmayan sayfaya bağlı öğe gizlenir; cache invalidation.
- Banner: tarih dışı banner görünmez; alt metin zorunlu.
- Yetki: Editor içerik yönetebilir, Support yalnızca iletişim mesajlarını görebilir; `is_system` sayfa silinemez.

---

## 8. Güvenlik notları

- **XSS:** Zengin metin yalnızca kayıt anında Purify'dan geçer ve `{!! !!}` yalnızca bu alanlarda; meta alanları ve banner metinleri her zaman `{{ }}`. JSON-LD `JSON_HEX_TAG`.
- **Open redirect:** Yönlendirme hedefleri varsayılan olarak site içi path; dış URL izin listesi. `?redirect=` gibi parametreler kullanılmaz.
- **ReDoS:** Regex yönlendirme varsayılan kapalı; açılırsa desen uzunluğu ≤ 200, yalnızca Süper Admin.
- **Besleme ifşası:** Besleme URL'i gizli token içerir ama içerik zaten herkese açık ürün verisidir; maliyet/stok adedi gibi iç veriler **beslemeye konmaz**.
- **Spam/bot:** İletişim, bülten: honeypot + Turnstile + rate limit; bülten çift onayı başkası adına abonelik ve "e-posta bombalama" riskini azaltır (onay e-postası gönderimi de e-posta başına 1/saat sınırlı).
- **Hesap/e-posta numaralandırma:** Bülten ve iletişim yanıtları e-postanın varlığını açığa çıkarmaz.
- **Analitik ve kişisel veri:** dataLayer'a PII yok; Pixel "advanced matching" kapalı (açılması rıza + aydınlatma + yurt dışı aktarım değerlendirmesi ister 🔎).
- **Dosya yükleme:** Banner/OG görselleri medialibrary üzerinden, SVG kapalı (SECURITY.md).
- **IDOR:** Önyüzde içerik herkese açık; panel kaynakları Policy ile. Taslak sayfa önizlemesi yalnızca imzalı, süreli URL ile.
- **Önbellek zehirlenmesi:** Canonical ve hreflang `APP_URL`'den üretilir, `Host` başlığından değil (`TrustHosts` middleware açık).

---

## 9. Kabul kriterleri

- [ ] Editör panelden sayfa, blog yazısı, menü ve banner'ı kod yazmadan yönetebiliyor; içerik her iki temada doğru görünüyor.
- [ ] Ürün, kategori, sayfa ve yazılar için meta başlık/açıklama, canonical, OG ve JSON-LD üretiliyor; Rich Results Test hatasız (uyarılar kabul edilebilir).
- [ ] `allow_indexing=false` iken site tamamen `noindex`; açıkken robots.txt ve sitemap doğru.
- [ ] Slug değişikliği ve silinen içerik otomatik 301/410 üretiyor; panelden CSV ile toplu yönlendirme eklenebiliyor.
- [ ] Google Merchant ve Meta beslemeleri doğrulayıcıdan geçiyor.
- [ ] Hiçbir analitik/pazarlama betiği rıza olmadan yüklenmiyor (testle kanıtlı); GA4 e-ticaret olayları doğru tutarla gidiyor.
- [ ] Bülten çift onaylı ve Faz 13 izin kaydı/İYS olayıyla bağlı; iletişim formu spam korumalı.
- [ ] Lighthouse SEO ≥ 95; `composer check` temiz; güvenlik incelemesi bulguları kapatılmış.

---

## 10. Açık sorular

1. Statik sayfa URL'i: `/hakkimizda` (kök slug, rota çakışma kontrolüyle) mı, `/sayfa/hakkimizda` mı? (SEO için kök daha temiz; çakışma kontrolü gerekir.)
2. `www` mı çıplak alan adı mı? Sonda `/` politikası? (Faz 18 alan adı kararıyla.)
3. Silinen ürünlerde varsayılan davranış: 410 mu, kategoriye 301 mi?
4. Filtre sayfalarından "SEO dostu" indekslenecek seçili kombinasyonlar (ör. `/kehribar-tesbih/33-lu`) ilk sürümde gerekli mi?
5. Bülten gönderimi için harici ESP (Mailchimp, Brevo, Sendloop vb.) mı, ileride kendi gönderim modülü mü? Harici ESP yurt dışındaysa KVKK md. 9 aktarım değerlendirmesi 🔎.
6. Regex yönlendirme gerekli mi? (Öneri: hayır.)
7. Meta CAPI / GA4 Measurement Protocol (sunucu tarafı) ilk sürümde mi?
8. Blog yorumları olacak mı? (Öneri: hayır — moderasyon ve spam yükü.)
9. Çok dil (EN) ne zaman? `hreflang` ve çevrilmiş slug yapısı hazır olacak ama içerik çevirisi kimde?
