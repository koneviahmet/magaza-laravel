# Geliştirme Planı — Çok Siteli E-Ticaret Altyapısı

> **Durum işaretleri:** `[ ]` yapılmadı · `[x]` tamamlandı · `[~]` devam ediyor · `[-]` iptal/ertelendi
> Her adım tamamlandığında burada işaretlenir ve [CHANGELOG.md](CHANGELOG.md) dosyasına not düşülür.
> Mimari kararlar için: [ARCHITECTURE.md](ARCHITECTURE.md) · [DECISIONS.md](DECISIONS.md)
> Fazların ayrıntılı uygulama planları: [plans/](plans/)

**Hedef:** Tek kod tabanından birden fazla mağaza sitesi çıkarabilen, tema seçilebilen, Laravel tabanlı, güvenli, sade ve kullanışlı bir e-ticaret altyapısı. İlk site: **tesbih mağazası**.

---

## İlerleme Özeti

| Faz | Başlık | Durum |
|---|---|---|
| 0 | Ortam, araçlar ve skill'ler | 🟡 Devam ediyor (ilk commit, uzak depo, plugin kurulumu) |
| 1 | Proje kurulumu ve temel altyapı | ✅ Tamamlandı (hata izleme hariç) |
| 2 | Çekirdek mimari (modüller, ayarlar, site yapılandırması) | ✅ Tamamlandı |
| 3 | Yönetim paneli (Filament) | ✅ Tamamlandı |
| 4 | Katalog (kategori, ürün, varyant, stok) | 🟡 Çekirdek tamam (kalanlar Faz 19'da) |
| 5 | Tema sistemi ve varsayılan tema | ✅ Tamamlandı (v2 ve canlı önizleme Faz 21'de) |
| 6 | Sepet ve ödeme adımları (checkout) | 🟡 Çekirdek tamam (ödeme yöntemi Faz 7, üye sepeti Faz 9) |
| 7 | Ödeme entegrasyonları | 🟡 iyzico + PayTR + havale + kapıda ödeme hazır; sandbox anahtarlarıyla canlı deneme ve iade kaldı |
| 8 | Sipariş yönetimi | 🟡 Çekirdek tamam (bildirimler Faz 12, kargo API'leri ve e-Arşiv ileride) |
| 9 | Müşteri hesabı | 🟡 Çekirdek tamam (sosyal giriş ve passkey bekliyor) |
| 10 | Kampanya, kupon ve fiyatlandırma kuralları | 🟡 Çekirdek tamam (müşteri grubu fiyatı, hediye çeki kaldı) |
| 11 | İçerik, SEO ve pazarlama | 🟡 Çekirdek tamam (banner/slider blokları Faz 21'de; hreflang ikinci dilde) |
| 12 | Bildirimler (e-posta, SMS) | 🟡 Çekirdek tamam (gerçek SMTP/SMS hesabıyla deneme, metin düzenleme kaldı) |
| 13 | Yasal uyum (KVKK, mesafeli satış) | 🟡 Altyapı tamam (metinler hukukçuda, İYS API entegrasyonu kaldı) |
| 14 | Güvenlik sertleştirme | ✅ Tamamlandı (canlıda HSTS/yedek hedefi/Turnstile anahtarları Faz 18'de) |
| 15 | Performans ve ölçeklenme | 🟡 Çekirdek tamam (Lighthouse/yük testi canlı benzeri ortamda — Faz 16–18) |
| 16 | Test, kalite ve CI | 🟡 Çekirdek tamam (ilk CI çalışması GitHub'a gönderince; tarayıcı testleri izin bekliyor) |
| 17 | Çoklu site dağıtımı | ✅ Tamamlandı (sunucu/barındırma seçimi Faz 18'de) |
| 18 | İlk site: tesbih mağazası yayına alma | 🟡 Kod tarafı hazır — kalan adımlar kullanıcıda (alan adı, hesaplar, anahtarlar, yasal metinler, ürünler) → [LAUNCH.md](LAUNCH.md) |
| 19 | Kalan kod işleri (dış bağımlılığı olmayanlar) | ✅ Tamamlandı (dış hesap gerektirenler planın §4'ünde) → [plan](plans/faz-19-kalan-kod-isleri.md) |
| 20 | Gelişmiş kurulum: web sihirbazı + `install.json` + kurulum API'si | ✅ Tamamlandı → [plan](plans/faz-20-web-kurulum.md) |
| 21 | WordPress tarzı tema sistemi (v2) | ✅ Tamamlandı → [plan](plans/faz-21-tema-sistemi-v2.md) · [THEMES.md](THEMES.md) · [HOOKS.md](HOOKS.md) |
| 22 | Eklenti (plugin) sistemi | ✅ Tamamlandı → [plan](plans/faz-22-eklenti-sistemi.md) · [PLUGINS.md](PLUGINS.md) |

---

## Faz 0 — Ortam, araçlar ve skill'ler

- [x] `docs/` klasörü ve dokümantasyon yapısı oluşturuldu
- [x] Geliştirme planı (bu dosya) hazırlandı
- [x] Önerilen skill/plugin listesi hazırlandı → [SKILLS.md](SKILLS.md)
- [~] Skill/plugin'ler önerildi, kurulum kullanıcıda (claude.ai plugin kartı)
- [x] PHP kurulumu — Homebrew ile **PHP 8.6.0** (gerekli eklentiler mevcut: intl, gd, zip, bcmath, pdo_mysql, sodium, exif)
- [x] Composer kurulumu — **Composer 2.11.3**
- [x] Veritabanı kurulumu — Homebrew MySQL servisi çalışıyor, `tesbih` veritabanı (utf8mb4) oluşturuldu
- [x] Redis kurulumu — **Redis 8.12** servisi çalışıyor
- [x] Node.js 20+ — mevcut: v20.15.1
- [~] Git: `git init` (main dalı) ve `.gitignore` yapıldı · ilk commit ve uzak depo bekliyor
- [x] Mimari kararlar onaylandı (2026-11-29) → DECISIONS.md

## Faz 1 — Proje kurulumu ve temel altyapı

- [x] Laravel'in güncel kararlı sürümüyle proje oluşturma — **Laravel 13.44.1**
- [x] `.env.example` düzenleme — `STORE_*`, `ADMIN_PATH`, MySQL, Redis; `config/store.php` eklendi
- [x] Türkçe dil dosyaları (`laravel-lang/common`), `APP_LOCALE=tr`, saat dilimi `Europe/Istanbul`
- [x] Kod kalitesi araçları: **Pint**, **Larastan** (seviye 5), **Pest 5** — `composer check` hepsini çalıştırır
- [x] Rector + rector-laravel yapılandırması (`rector.php`), iskelete uygulandı (`strict_types`, dönüş tipleri)
- [x] Vite 8 + Tailwind CSS 4 (Alpine.js Livewire ile birlikte gelir) — Node `.nvmrc` ile 26'ya sabitlendi
- [x] Livewire kurulumu — **Livewire 4.4**
- [x] Kuyruk (Redis, predis istemcisi) + Laravel Horizon 5.52 (`/yonetim/horizon`)
- [-] Hata izleme (Sentry veya Laravel Nightwatch) — hesap/servis seçimi gerektiği için Faz 18'e (yayın öncesi) ertelendi
- [x] Log yapılandırması: günlük dosya, 14 gün saklama (kritik hata bildirimi hata izleme ile birlikte gelecek)
- [x] Temel `README.md` (kurulum, geliştirme, kalite komutları)

## Faz 2 — Çekirdek mimari

- [x] Modüler klasör yapısı (`app/Domain/{Catalog,Cart,Checkout,Order,Customer,Payment,Shipping,Promotion,Content,Shared}`)
- [x] **Ayarlar sistemi** (veritabanında, Redis önbellekli; `spatie/laravel-settings`) — `app/Settings`
  - [x] Genel (`GeneralSettings`): mağaza adı, slogan, logo, iletişim, WhatsApp, sosyal medya, bakım modu
  - [x] Ticari (`CommerceSettings`): para birimi, KDV oranları, KDV dahil/hariç, 30 gün en düşük fiyat, misafir checkout
  - [x] E-posta (`MailSettings`) ve SEO (`SeoSettings`) grupları · [ ] Kargo ve ödeme grupları → Faz 6 ve 7'de
- [x] **Site yapılandırması**: `Store` servisi + `store()` / `money()` yardımcıları (DB ayarı → config/.env katmanlı)
- [x] Çoklu dil altyapısı: `spatie/laravel-translatable` kuruldu, `STORE_LOCALES` (modellerde kullanım Faz 4'te)
- [x] Çoklu para birimi altyapısı: `Currency` enum (TRY, USD, EUR, GBP); kur tablosu ileride
- [x] `Money` value object (kuruş integer, yarım yukarı yuvarlama, allocate, TR biçim) + `VatCalculator` — 28 birim testi
- [x] Medya yönetimi: `spatie/laravel-medialibrary` kuruldu, `media` tablosu (WebP/AVIF dönüşümleri ürün modeliyle Faz 4'te)
- [x] Rol & yetki: `Roles` / `Permissions` enum'ları, idempotent seeder, Süper Admin `Gate::before`, Horizon yetkiye bağlandı
- [x] Aktivite kaydı (`spatie/laravel-activitylog`) — ayar değişiklikleri otomatik kaydediliyor
- [x] Olay altyapısı: Laravel events kuralı belirlendi (`app/Domain/*/Events`); somut olaylar ilgili fazlarda
- [x] Site genişletme noktası: `SiteServiceProvider` → `sites/{code}/bootstrap.php` ve `lang/*.json`

## Faz 3 — Yönetim paneli (Filament)

- [x] Filament 5.12 kurulumu, `/yonetim` yolu (`ADMIN_PATH` ile değiştirilebilir)
- [x] Panel teması: marka adı/logo/favicon `store()`'dan, ana renk `AdminSettings`'ten (varsayılan kehribar-kahve)
- [x] Gösterge paneli: Mağaza, Sistem (yetkiye bağlı), Son aktiviteler · satış/sipariş/stok widget'ları ilgili fazlarda
- [x] Ayarlar kümesi: Genel, Ticari, SEO, E-posta, Panel görünümü (doğrulamalı, SVG kapalı, yalnızca https sosyal bağlantı)
- [x] Yönetici yönetimi (oluştur/düzenle/pasifleştir/2FA sıfırla — silme yok) + salt okunur Roller ve yetkiler matrisi
- [x] Aktivite kaydı ekranı (salt okunur, filtreli, eski/yeni değer farkı)
- [x] Admin girişinde 2FA zorunlu (doğrulama uygulaması + kurtarma kodları)
- [x] Panel dili kullanıcı başına (TR varsayılan, EN)

Ek olarak yapılanlar:
- [x] `php artisan store:make-admin` — ilk yöneticiyi oluşturur (şifre gizli sorulur)
- [x] Giriş ve başarısız giriş denetim kaydı (e-posta maskeli, şifre asla loglanmaz), `last_login_at`
- [x] `ADMIN_ALLOWED_IPS` ile panel + Horizon IP kısıtlaması (listede değilse 404)
- [x] Horizon paneli `/yonetim/horizon`, menüde (yalnızca `view system` yetkisi)
- [x] Kurallar Action'larda: kendini pasifleştiremez, son aktif Süper Admin korunur, Yönetici/Süper Admin rolünü yalnızca Süper Admin atar
- [x] Giriş denemesi sınırı 5/dk: panel (Filament yerleşik) ve mağaza (`FortifyServiceProvider`, e-posta + IP) — Faz 14'te doğrulandı

## Faz 4 — Katalog

- [x] Kategoriler: sınırsız alt kategori (nested set), yukarı/aşağı sıralama, görsel + banner, SEO, kategoriye bağlı filtre özellikleri; döngüsel taşıma ve dolu kategori silme engelli
- [x] Markalar (logo, sıralama, https web sitesi)
- [x] Ürünler: ad, Türkçe slug, kısa/uzun açıklama (HTML temizleyiciden geçer), SKU, barkod, galeri (WebP dönüşümleri kuyrukta), YouTube/Vimeo video
- [x] Ürün özellikleri: 5 tür (seçim, çoklu seçim, sayı, metin, evet/hayır), filtrelenebilir; 12 tesbih özelliği hazır
- [x] **Varyantlar**: eksen seçimiyle kombinasyon üretici (var olanı atlar, üst sınır), varyant bazlı SKU/fiyat/stok · [ ] varyanta özel görsel seçimi
- [x] Stok: takip aç/kapat, yalnızca-ekleme stok hareketleri (satır kilitli), giriş/çıkış/sayım, düşük stok olayı + dashboard widget'ı, ön sipariş ve tedarik tarihi
- [x] Fiyat: liste, indirimli, indirim tarih aralığı, KDV oranı (ayardakilerle sınırlı), maliyet; **fiyat geçmişi** kaydı (Faz 13 için)
- [x] Ürün durumu: taslak / yayında / arşiv; ileri tarihli yayın; yayın kontrolü (ad, aktif varyant, fiyat > 0)
- [x] İlgili / çapraz / üst satış (19.2)
- [x] Rozetler (Yeni, El Yapımı, Sınırlı Sayıda, Çok Satan, Sertifikalı) — ürüne atama
- [x] Toplu içe/dışa aktarma (CSV) — `store:import-products` (Faz 18) + `store:export-products` ve panelde "CSV indir" (19.3)
- [x] Yorumlar: düz metin, onay kuyruğu (menüde bekleyen sayısı), onayla/reddet/yanıtla, puan ortalaması · mağaza formu Faz 5'te
- [~] Arama: normalize `search_text` + MySQL FULLTEXT indeksi, panelde arama · mağaza araması `/ara` (Faz 5) · Scout ileride

Ek olarak yapılanlar:
- [x] Katalog ayarları sayfası (düşük stok eşiği, sayfa başına ürün, yorum onayı, kombinasyon sınırı)
- [x] Ürün varken para birimi değiştirilemez (Ticari ayarlar)
- [x] Dashboard: Katalog özeti ve Düşük stok widget'ları
- [x] Demo katalog: 12 kategori, 2 marka, 5 ürün (varyantlı, tek parça, ön siparişli, düşük stoklu, taslak) — yalnızca yerel
- [x] Zamanlanmış görev: başlayan/biten indirimleri fiyat geçmişine yazma (`catalog:refresh-scheduled`, 19.4)
- [ ] Çok dilli içerik girişi (TR/EN sekmeleri) — ikinci dil açıldığında

## Faz 5 — Tema sistemi ve varsayılan tema

> Ayrıntılı tasarım: [THEMES.md](THEMES.md)

- [x] `ThemeManager`: keşif + doğrulama, aktif tema (ayar → .env → sade), zincir `sites/{code}` → tema → parent → sade, her istekte uygulanır
- [x] `theme.json` manifest yapısı ve doğrulaması (slug, semver, parent döngüsü, alan türleri, token adları)
- [x] Tema başına Vite girişleri (`themes/*/assets/css/theme.css` otomatik bulunur), ortak `resources/css/theme-core.css`, yazı tipleri kendi sunucumuzdan (@fontsource)
- [x] Tema ayarları: renkler, yazı tipleri, yazı boyutu, köşe, ürün ızgarası, logo konumu, sabit üst menü, duyuru metni — alt tema birleştirir
- [x] Panelden tema seçme ve ayarlar (Ayarlar → Tema) · [x] canlı önizleme → **21.8**
- [x] **Bölüm tabanlı ana sayfa**: karşılama, güven unsurları, kategori vitrini, öne çıkanlar, yeni gelenler, metin — panelde sürükle-bırak · [x] slider, banner, bülten → **21.6** (blok kütüphanesi)
- [x] Tasarım belirteçleri → CSS değişkenleri (beyaz liste, ana renk üstü yazı rengi otomatik, önbellek revision ile)
- [x] Varsayılan tema **"Sade"**: sade, hızlı, mobil öncelikli
  - [x] Üst menü (açılır alt kategoriler), mobil çekmece menü, arama, duyuru çubuğu
  - [x] Ana sayfa (bölümlerden)
  - [x] Kategori/marka/arama listesi: özellik + varyant ekseni filtreleri, fiyat aralığı, stoktakiler, 5 sıralama, sayfalama
  - [x] Ürün detay: galeri, varyant seçici (fiyat/stok/SKU anlık), özellik tablosu, açıklama, yorumlar, benzer ürünler, JSON-LD · [x] zoom ve tam ekran galeri (19.9) · [x] sepete ekle (Faz 6)
  - [x] Sepet (tam sayfa, Faz 6) · [ ] yan çekmece → 21.6
  - [x] Checkout sayfaları (Faz 6–7)
  - [x] Hesabım sayfaları (Faz 9)
  - [x] 404/500 tema hata sayfaları, bakım modu sayfası · [x] statik sayfa/blog (Faz 11)
- [~] Erişilebilirlik: içeriğe geç bağlantısı, odak halkası, etiketli formlar, aria-live fiyat/stok, hareket azaltma · [x] otomatik axe testi (CI, 19.14)
- [x] İkinci tema **"Zarif"** (Sade'den türer: kendi renkleri, serif başlık, ürün kartı, hero, çeviri; gerisi Sade'den)

Ek olarak yapılanlar:
- [x] Mağaza bakım modu (yöneticiler görmeye devam eder, ziyaretçiye 503)
- [x] SEO: sayfa başlığı şablonu, açıklama, canonical, Open Graph, robots (indeksleme ayarına bağlı), Google doğrulama
- [x] Temadan bağımsız veri sözleşmesi: `ProductCard`, `ProductPage`, `Image`, `Seo` (`app/View/Data`)
- [x] Geliştirici durum sayfası `/durum`'a taşındı (canlıda kapalı)
- [x] `make:theme`, `theme:list` komutları ve tema ekran görüntüleri → **21.11**

## Faz 6 — Sepet ve checkout

- [x] Sepet servisi: veritabanında, çerezde rastgele token (DB'de yalnızca hash'i), satır kilitli ekle/güncelle/sil · [ ] üye sepeti ve girişte birleştirme → Faz 9
- [x] Sepette stok/fiyat/yayın durumu her istekte yeniden doğrulanır; "fiyat değişti" uyarısı; tek fiyat noktası `CartPricer`
- [x] Misafir satın alma (ayarla kapatılabilir) · [ ] üye satın alma → Faz 9
- [x] Tek sayfa ödeme: iletişim → adres → fatura → kargo → ek seçenekler → sözleşme onayı; il/kargo/hediye paketi değişince toplam anında güncellenir · [ ] ödeme yöntemi adımı → Faz 7
- [~] 81 il (plaka kodu, bölge, Türkçe sıralama) · [ ] ilçe/mahalle veri seti (lisans kararı bekliyor) — şimdilik ilçe serbest metin
- [x] Fatura: bireysel (isteğe bağlı TCKN, algoritma doğrulamalı) / kurumsal (unvan, VKN algoritmalı, vergi dairesi); farklı fatura adresi
- [x] Kargo yöntemleri: sabit, ağırlık kademeli, bölge/il bazlı; X TL üzeri ücretsiz; il kısıtı; min/maks tutar; panelden yönetim · [ ] desi hesabı
- [x] Sipariş notu, hediye paketi (ücret + KDV ayardan) ve hediye notu
- [~] Sepette `last_activity_at`, e-posta ve pazarlama izni alanları hazır · [x] terk edilmiş sepet hatırlatması (Faz 12, `AbandonedCartActions`)

Ek olarak yapılanlar:
- [x] `PlaceOrderAction`: idempotent (aynı oturumdan ikinci sipariş yok), sabit kilit sırası, fiyat sunucuda yeniden hesaplanır ve onaylanan tutarla karşılaştırılır
- [x] Sipariş anında stok düşümü + rezervasyon (varsayılan 30 dk); süresi dolunca stok iadesi ve iptal (her dakika zamanlanmış görev)
- [x] Sipariş tabloları: sipariş, satırlar, adresler (metin kopyası), KDV dökümü, durum geçmişi, yıllık sipariş numarası `TSB-2026-000001`
- [x] Ön bilgilendirme formu ve mesafeli satış sözleşmesi: siparişe göre üretilir, onay anı/IP ile hash'li ve değiştirilemez kaydedilir · **şablonlar taslak, hukukçu onayı gerekli**
- [x] Sipariş onay sayfası gizli bağlantıyla (misafir erişimi), panelde salt okunur sipariş listesi
- [x] İstek sınırları: sepet 60/dk, sipariş 10/dk + 30/saat/IP
- [x] Müşteri tablosu (K-012) oluşturuldu; giriş/kayıt Faz 9'da

## Faz 7 — Ödeme entegrasyonları

- [x] `PaymentGateway` arayüzü + `PaymentManager` (extend ile yeni sağlayıcı); sürücüler durum değiştirmez
- [x] **iyzico** Ödeme Formu (resmi SDK, 3D Secure iyzico'da, taksit ayarı, yanıt imzası doğrulaması, fraud incelemesi) · [ ] sandbox anahtarıyla gerçek deneme
- [x] **PayTR** iFrame API (dokümandaki token ve bildirim hash'i, düz "OK" yanıtı, taksit vade farkı) · [ ] test mağazasıyla gerçek deneme
- [x] Havale/EFT: IBAN doğrulamalı banka hesapları, sipariş sayfasında talimat + kopyala, 48 saat stok ayırma, panelde "Havaleyi onayla" (tutar birebir eşleşmeli) · [ ] müşterinin "ödemeyi yaptım" bildirimi
- [x] Kapıda ödeme: ek ücret (KDV'li), min/maks tutar, kargo yöntemi desteklemiyorsa gizli; sipariş doğrudan onaylı, stok taahhütlü; panelde "Kapıda tahsil edildi"
- [x] Dönüş/bildirim: imza (hash_equals) doğrulaması, bildirim kutusu ile idempotency, ödeme → sipariş sabit kilit sırası, tutar kontrolü, tek "ödendi" yolu, bir siparişte tek başarılı ödeme (DB benzersizliği), geç ödeme incelemeye
- [x] İade (tam/kısmi) sağlayıcı API'siyle (19.11) — canlıda sandbox/test anahtarıyla doğrulama kullanıcıda
- [x] Ödeme kaydı: denemeler, sağlayıcı etkileşimleri (maskelenmiş yük), yalnızca kartın son 4 hanesi
- [x] Panelden kart sağlayıcısı seçimi (iyzico / PayTR / yerel test), sağlayıcı başına test/canlı mod, anahtarlar şifreli ve formda geri gösterilmiyor

Ek olarak yapılanlar:
- [x] Ödeme adımında yöntem seçimi; kapıda ödeme ücreti toplama ve KDV dökümüne yansır
- [x] Başarısız kart ödemesinde sipariş sayfasından "Ödemeyi tekrar dene" (eski deneme "superseded")
- [x] Ödeme dönüşünden sonra imzalı sipariş bağlantısı (oturum çerezine bağımlı değil)
- [x] Panel: Ödeme ayarları, Banka hesapları, sipariş ayrıntısında ödeme denemeleri; yeni yetki `manage payments` (Yönetici)
- [x] Yeni sipariş durumu "Onaylandı" (ödeme alınınca / kapıda ödemede)

## Faz 8 — Sipariş yönetimi

- [x] Sipariş durum makinesi: ödeme bekleniyor → onaylandı → hazırlanıyor → kargoda → teslim edildi / incelemede / iptal / iade (aktör bazlı izinler, kilitli geçiş, durum geçmişi, `OrderStatusChanged` olayı)
- [x] Sipariş numarası formatı (siteye göre önek, örn. `TSB-2026-000123`; iade talepleri `TSBR-2026-00001`)
- [x] Admin sipariş ekranı: sekmeler (hazırlanacak, ödeme bekleyen, kargoda, incelemede…), işlem düğmeleri, not (iç / müşteriye görünür), durum geçmişi
- [x] Kargo takip numarası girişi, kısmi gönderi, panelden tanımlı takip bağlantısı şablonları
- [x] Müşteriye kargo/durum bildirimi (e-posta, SMS) — Faz 12
- [ ] Kargo entegrasyonları (ileride): Yurtiçi, Aras, MNG, Sürat, HepsiJet
- [x] Sipariş özeti ve paketleme fişi — yazdırılabilir HTML ("PDF olarak kaydet"); resmî fatura değildir (K-045)
- [ ] E-Fatura / e-Arşiv entegrasyonu (ileride: Paraşüt, Logo, Mikro vb.)
- [x] İade/değişim talepleri (RMA): müşteri sipariş sayfasından talep, panelde onay/ret/teslim alma (stoğa dönüş seçimli)/iade kaydı
- [x] Stok düşümü ve iptalde stok iadesi (transaction + kilit; kargoya verilmiş adetler stoğa dönmez)
- [x] Müşteri tarafı: durum çizelgesi, kargo takibi, mağaza notları, iptal (hazırlanmadan önce), misafir sipariş takibi (`/siparis-takip`)
- [x] Para iadesinin sağlayıcı API'siyle yapılması (19.11, K-090); elle iade akışı korunur

## Faz 9 — Müşteri hesabı

- [x] Ayrı `customer` guard + `customers` tablosu (personel oturumundan bağımsız — K-048)
- [x] Kayıt / giriş / çıkış / şifre sıfırlama / şifre değiştirme (Laravel Fortify, tema ekranları, Türkçe yollar)
- [x] E-posta doğrulama; e-posta değişince yeniden doğrulama (mevcut şifre istenir)
- [ ] Sosyal giriş (Google, Apple — isteğe bağlı, Socialite) — sağlayıcı anahtarları gerekir
- [x] Müşteri için isteğe bağlı 2FA (19.10) · passkey ileride
- [x] Adres defteri (bireysel/kurumsal; ödeme adımında varsayılan adres otomatik dolar, "adresimi kaydet")
- [x] Sipariş geçmişi ve sipariş takibi (doğrulanmış e-posta; misafir siparişleri doğrulamadan sonra hesaba bağlanır)
- [x] Sepetin hesaba bağlanması (girişte cihazlar arası birleştirme, çıkışta çerez bırakılır)
- [x] Favoriler (istek listesi)
- [x] Stok gelince haber ver (Faz 12, çift onaylı)
- [x] Hesap silme (bekleme süreli anonimleştirme, siparişler korunur) ve veri indirme (JSON) — KVKK
- [x] Panel: müşteri listesi/detayı, askıya alma, doğrulama/sıfırlama e-postası gönderme, telefon maskeleme

## Faz 10 — Kampanya ve kuponlar

- [x] Saf, deterministik kampanya motoru (`PromotionEngine`: tamsayı kuruş, satıra oransal dağıtım, KDV indirimli tutardan)
- [x] Kupon kodları (yüzde / sabit tutar / ücretsiz kargo; min. sepet, min. adet, ilk sipariş, toplam ve müşteri başı limit, tarih, kişiye özel kod)
- [x] Toplu kupon üretimi (kriptografik rastgele, karışabilen karakter yok)
- [x] Otomatik kampanyalar (kategori/marka/ürün indirimi, X al Y öde, N. ürüne %Z, ücretsiz kargo; indirimli ürünleri hariç tutma)
- [x] Kampanya öncelik ve birleşebilirlik kuralları (birleşebilir yığın vs. tek başına — müşteri lehine en iyi seçim, K-053)
- [x] Kullanım kaydı sipariş anında kilitle; iptal/ödeme zaman aşımında kullanım hakkı geri verilir
- [x] Siparişte indirim kopyası (`order_adjustments`, satır `discount_amount`) — kampanya silinse de değişmez
- [x] Panel: Kampanya ve kuponlar ekranı, kupon kodları (tek tek / toplu, pasifleştirme)
- [x] Kademeli sepet indirimi (500 ₺ → %5, 1.000 ₺ → %10) — 19.5
- [ ] Müşteri grubu bazlı fiyat (bayi/toptan — isteğe bağlı)
- [x] Ürün sayfasında kampanya rozeti ve kampanya koşulları sayfası (19.6)
- [ ] Hediye çeki (ileride — ödeme aracı olarak, Faz 7 sürücüsü)

## Faz 11 — İçerik, SEO ve pazarlama

- [x] Statik sayfalar (Hakkımızda, İletişim, SSS…) — HTML temizleme, iletişim şablonu
- [x] Blog (kategori; taslak / zamanlanmış yayın, kapak görseli, okuma süresi)
- [x] Blog etiketleri (19.7)
- [x] Menü yöneticisi (üst menü — boşsa kategori ağacı; alt bilgi menüsü sütunlarla; güvenli bağlantılar)
- [x] Banner / slider yöneticisi → **21.6** (blok kütüphanesi)
- [x] SEO: meta başlık/açıklama, canonical, Open Graph (sayfa ve yazılar dahil)
- [ ] `hreflang` (ikinci dil eklenince)
- [x] Schema.org: Product (Faz 4), BreadcrumbList, Organization + WebSite/SearchAction, BlogPosting
- [x] Otomatik `sitemap.xml` ve `robots.txt` (dizinleme kapalıyken her şeyi engeller)
- [x] 301/302/410 yönlendirme yöneticisi + adres değişince otomatik 301 (ürün, kategori, marka, sayfa, yazı; zincir/döngü yok)
- [x] Google Merchant / Meta katalog XML beslemesi (gizli adres, varyant bazlı)
- [x] Google Analytics 4, Google Tag Manager, Meta Pixel — yalnızca çerez onayıyla (onay bandı Faz 13)
- [x] Bülten aboneliği (çift onay, tek tip yanıt, tuzak alanı, CSV dışa aktarma)
- [x] İletişim formu (tuzak alanı + hız sınırı, panelde mesaj kutusu)

## Faz 12 — Bildirimler

- [x] Markalı e-posta şablonu (mağaza adı/logo, tema ana rengi, alt bilgide iletişim bilgileri)
- [x] Müşteri e-postaları: sipariş alındı (havalede IBAN, kapıda ödeme notu), ödeme alındı, kargoya verildi (takip), teslim edildi (cayma süresi), iptal, iade talebi durumları
- [x] Kartla ödemede teyit ödeme alınınca; ödenmemiş denemeye e-posta gitmez
- [x] Hesap e-postaları (doğrulama, şifre sıfırlama) markalı şablonla
- [x] Admin bildirimleri: yeni sipariş, ödeme incelemesi, sipariş incelemede, düşük stok, yeni yorum, iade talebi, iletişim mesajı (panel zili + seçili olanlar e-posta)
- [x] SMS sağlayıcı arayüzü + Netgsm REST v2 (resmi dokümandan doğrulandı) + deneme (log) sürücüsü
- [ ] İleti Merkezi sürücüsü (resmi doküman doğrulanınca)
- [x] Stok gelince haber ver (üyede doğrudan, misafirde onaylı; tek sefer)
- [x] Terk edilmiş sepet hatırlatması (yalnızca ticari ileti izni olanlara, sepet başına bir kez, sepeti geri yükleme bağlantısı)
- [x] Tüm bildirimler kuyrukta, veritabanı işlemi tamamlandıktan sonra, yeniden denemeli; gönderim kaydı (alıcı maskeli)
- [x] Panel: Ayarlar → Bildirimler (kapatılabilir bildirimler, SMS, terk edilmiş sepet, deneme SMS, önizleme), Bildirim kayıtları
- [x] Panelden düzenlenebilir konu/metin blokları (19.8)
- [ ] Bounce/şikâyet webhook'u ve gönderim engel listesi (transaksiyonel e-posta servisi seçilince)

## Faz 13 — Yasal uyum (Türkiye)

- [x] Sürümlü yasal metin yönetimi (taslak → yayın; yayınlanan sürüm değişmez/silinmez, içerik özeti): aydınlatma, çerez politikası, iptal/iade, kullanım koşulları, ticari ileti onay metni, sipariş şablonları
- [ ] Yasal metinlerin içeriği — **hukukçu tarafından** yazılıp panelden yayınlanacak (iskeletler taslak olarak hazır)
- [x] KVKK aydınlatma (okundu) ve açık rıza ayrı; rıza/izin kayıtları yalnızca eklenir, gösterilen metin sürümüyle (kayıt, profil, bülten, iletişim, çerez bandı)
- [x] Çerez onay bandı (zorunlu / analitik / pazarlama; "Tümünü reddet" ve "Kabul et" eşit; tercih yönetimi; politika yeni sürümde yeniden sorulur; alt bilgide "Çerez ayarları")
- [x] Mesafeli satış sözleşmesi ve ön bilgilendirme formu (Faz 6'dan: siparişe göre doldurulur, sipariş anında değişmez kopya) + onaylanan hâlleri sipariş e-postasına ek
- [x] İptal/iade koşulları sayfası (`/yasal/iptal-ve-iade-kosullari`, yayınlanınca)
- [x] Ticari elektronik ileti izni kaydı + İYS'ye yükleme için izinli e-posta listesi (CSV)
- [ ] İYS API ile otomatik bildirim (resmi doküman ve hesap bilgisi gerekli)
- [x] Fiyat etiketi: indirimlerde "son 30 günün en düşük fiyatı" (fiyat geçmişinden; ayardan açılır)
- [x] KVKK ilgili kişi başvuru formu ve panelde yasal süre takibi
- [x] Satıcı tanıtıcı bilgileri alt bilgide (unvan, MERSİS, ticaret sicil, ETBİS, KEP, adres)
- [x] Periyodik imha (iletişim mesajları, terk edilmiş sepetler, tamamlanmamış ödeme oturumları; siparişler korunur) — süreler panelden

## Faz 14 — Güvenlik sertleştirme

> Ayrıntılar: [SECURITY.md](SECURITY.md)

- [x] Güvenlik başlıkları (CSP — istek başına nonce, HSTS (canlı + HTTPS), X-Frame-Options, Referrer-Policy, Permissions-Policy, nosniff, COOP); mağaza ve panel için ayrı CSP; rapor modu ve `/csp-report`
- [x] Satır içi olay öznitelikleri kaldırıldı (`onchange`/`onclick` → Alpine / nonce'lu betik); tüm `<script>`/`<style>` nonce'lu
- [x] Rate limiting: giriş, kayıt (hata düzeltildi), şifre sıfırlama, ödeme, kupon, sipariş takibi, iletişim/bülten/stok/KVKK formları, arama, CSP raporu
- [x] Bot koruması (Cloudflare Turnstile — resmi dokümandan): kayıt, şifre sıfırlama, iletişim, bülten, stok alarmı, KVKK başvurusu, sipariş takibi (anahtar girilince açılır)
- [x] Admin 2FA zorunlu (Faz 3), admin IP kısıtlama (Faz 3); güvenilir vekil (CDN) ayarı
- [x] Tüm form girişleri için FormRequest / doğrulama (Faz 6–13); Policy/Gate kapsamı denetlendi
- [x] IDOR koruması (müşteri yalnızca kendi sipariş/adres/favorisi — testli)
- [x] Dosya yükleme: yalnızca JPEG/PNG/WebP (SVG kapalı) — form ve medya koleksiyonu düzeyinde, boyut sınırı
- [x] Ödeme callback'lerinde imza + tutar + idempotency (Faz 7)
- [x] Bağımlılık taraması: `composer audit` ve `npm audit` temiz (CI'a bağlanması Faz 16)
- [x] Gizli anahtar yönetimi (`.env` ve `storage/` içerikleri depoya girmez; sağlayıcı anahtarları şifreli ayar)
- [x] Yedekleme (`spatie/laravel-backup` 10.5): veritabanı + medya, AES şifreli, günlük + temizlik + izleme; uzak hedef canlıda
- [x] Güvenlik incelemesi (bu faz): bulgular ve düzeltmeler CHANGELOG'da; mimari güvenlik testleri

## Faz 15 — Performans

> Ayrıntılar: [PERFORMANCE.md](PERFORMANCE.md)

- [x] Sorgu optimizasyonu (N+1 önleme, strict mode geliştirmede/testte açık; sorgu bütçesi testleri; indeksler denetlendi)
- [x] Önbellek: ayarlar (istek içi memo dahil), menüler, kategori ağacı; sepet/fiyat/stok bilinçli olarak önbelleksiz
- [ ] Tam sayfa önbellek (misafirler için) — ölçüme göre ertelendi (K-076)
- [x] Görsel optimizasyonu: WebP, `srcset`/`sizes`, `width`/`height`, lazy-load, LCP görseline `fetchpriority`
- [x] AVIF (GD/Imagick destekliyorsa; 19.12)
- [x] CDN desteği (medya için S3/R2 uyumlu disk + CSP'de otomatik köken)
- [x] Mağazada Livewire paketi yerine yalnızca Alpine (JS 84 KB → 15,6 KB gzip)
- [x] Görsel dönüşümleri ayrı kuyrukta (Horizon `media` gözetmeni)
- [x] Laravel Octane değerlendirmesi (ertelendi — PERFORMANCE.md)
- [ ] Core Web Vitals ve Lighthouse ≥ 90 (mobil) — canlı benzeri ortamda CI ile (Faz 16)

## Faz 16 — Test, kalite ve CI

> Ayrıntılar: [TESTING.md](TESTING.md)

- [x] Pest birim testleri: fiyat (Money), KDV, kupon/kampanya motoru, kargo hesaplayıcıları, T.C./VKN, slug
- [x] Pest feature testleri: checkout akışı, ödeme callback'leri, yetkilendirme/IDOR, sipariş, iade, bildirim, yasal, güvenlik, performans bütçesi (337 test)
- [x] Tarayıcı testleri (Playwright + axe) — yalnızca CI'da (19.14); yerelde indirme yok
- [x] Larastan seviye 6 temiz (7: ~108 bulgu — sonraki hedef)
- [x] Mimari testleri (katmanlar, final Action'lar, değişmez değer nesneleri, `env()` yalnızca config, güvenlik)
- [x] Testlerde dış HTTP isteği engelli (`Http::preventStrayRequests`)
- [x] GitHub Actions: biçim + Rector + Larastan + testler (PHP 8.5/8.6, MySQL, paralel, kapsam raporu) + ön yüz derlemesi + `composer/npm audit` + gitleaks; gecelik Lighthouse ve güvenlik uyarıları; Dependabot
- [x] `composer ci`: CI'ın yerel karşılığı
- [x] Kod kapsamı kapısı: `app/Domain` satır kapsamı %80 (CI, 19.13) — ilk ölçüm CI'da

## Faz 17 — Çoklu site dağıtımı

> Ayrıntılar: [DEPLOY.md](DEPLOY.md)

- [x] Site başına kurulum şablonu (`.env.example` + güvenli `EnvWriter`) ve `php artisan store:install` sihirbazı (etkileşimli + etkileşimsiz)
- [x] Kurulum sihirbazı: site kodu, ad, alan adı, tema, para birimi, diller, sipariş öneki, panel yolu, Süper Admin (şifre seçenek olarak alınmaz), demo veri
- [x] `store:doctor` (sağlık + yayın öncesi denetim; canlıda engeller hata) ve `store:update` (dağıtım kancası); zamanlayıcı nabzı
- [x] Demo veri seeders (tema önizlemesi için — `DemoCatalogSeeder`, `--demo`)
- [x] Çekirdek güncelleme stratejisi: semver `core_version`, genişlet → daralt migration kuralı, halka bazlı dağıtım + sağlık kontrolü + otomatik geri alma
- [x] Siteye özel override klasörü (`sites/{site}/` — görünüm, çeviri, bootstrap; kurulumda iskelet)
- [x] Site izolasyonu: önbellek, Redis, oturum çerezi ve Horizon önekleri `STORE_CODE`'dan
- [x] Dağıtım: Forge / Ploi / yalın VPS (`deploy/deploy.sh` + nginx/supervisor/cron/php.ini şablonları); Docker ertelendi
- [x] Sıfır kesintili dağıtım (atomik sürüm klasörü) + GitHub Actions `deploy.yml`
- [ ] **(İleri aşama, isteğe bağlı)** Tek kurulumda çok mağaza: `stancl/tenancy` ile alan adına göre tenant

## Faz 18 — İlk site: tesbih mağazası

> Uygulanacak sıra ve sorumlular: [LAUNCH.md](LAUNCH.md)

- [ ] Marka kimliği: logo, renk, yazı tipi → tema ayarları (**kullanıcı**: marka varlıkları)
- [x] Kategori yapısı — `sites/tesbih/catalog/categories.php` + `store:import-categories` (idempotent; son liste kullanıcı onayında)
- [x] Ürün özellikleri (malzeme, boncuk sayısı/ölçüsü/şekli, renk, püskül, imame, ağırlık, el yapımı, menşe, sertifika) — `CatalogAttributesSeeder`
- [x] Toplu ürün içe aktarma: `store:import-products` (CSV şablonu, deneme kipi, SKU ile güncelleme, SKU'ya göre görsel eşleme)
- [ ] Ürün girişleri ve fotoğraflar (**kullanıcı**)
- [x] Yedek geri yükleme tatbikatı: `store:restore-drill` (aylık otomatik, `--import` ile tam yükleme) + [RUNBOOK-RESTORE.md](RUNBOOK-RESTORE.md)
- [x] Yayın sonrası duman testi `deploy/smoke.sh` (dağıtım iş akışına eklendi) ve canlı `.env` şablonu `deploy/env.production.example`
- [x] Yayın rehberi [LAUNCH.md](LAUNCH.md) (kararlar, kurulum sırası, CSV kolonları, yayın günü, geri dönüş)
- [ ] Hata izleme kurulumu (Sentry EU önerisi — **kullanıcı kararı** bekliyor)
- [ ] İlk geri yükleme provası canlı/staging sunucuda; RTO/RPO kaydı
- [ ] Ödeme sağlayıcı hesapları (canlı anahtarlar — **kullanıcı tarafından girilecek**)
- [ ] Yasal metinlerin firmaya göre doldurulması
- [ ] Alan adı, SSL, e-posta (SPF/DKIM/DMARC)
- [ ] Canlıya alma kontrol listesi (bkz. SECURITY.md → Yayın öncesi kontrol)
- [ ] Google Search Console ve Analytics kurulumu

## Faz 19 — Kalan kod işleri

> Ayrıntılı plan: [plans/faz-19-kalan-kod-isleri.md](plans/faz-19-kalan-kod-isleri.md) · Dış hesap/karar gerektirenler planın §4 listesinde

- [x] 19.1 PLAN temizliği: yapılmış ama işaretsiz 11 madde işaretlendi, kalanlar Faz 19/21 adımlarına bağlandı
- [x] 19.2 İlgili / çapraz / üst satış: panelde "İlişkili ürünler" sekmesi, ürün sayfasında "Bir üst model", sepette çapraz satış
- [x] 19.3 Ürün dışa aktarma: `store:export-products` + panel "CSV indir"; içe aktarmayla aynı kolonlar (gidiş-dönüş testli), CSV formül enjeksiyonu koruması
- [x] 19.4 `catalog:refresh-scheduled` (5 dk): başlayan/biten indirimde fiyat geçmişi, liste fiyatı (min/max) ve `ProductPriceChanged` — **eskimiş liste fiyatı hatası düzeltildi**
- [x] 19.5 Kademeli sepet indirimi: `tiered_percentage` (5 kademeye kadar, kapsamdaki ürün tutarına göre), panel alanları, sepette "X ₺ daha ekleyin, %Y kazanın" ipucu
- [x] 19.6 Kampanya rozeti (ürün kartı + ürün sayfası) ve `/kampanyalar`, `/kampanya/{slug}` koşul sayfaları; panelde "Sitede göster" + adres; site haritası ve alt bilgi bağlantısı
- [x] 19.7 Blog etiketleri: panelde etiket alanı (öneri listeli, en fazla 10), `/blog/etiket/{slug}`, yazıda etiket bağlantıları; tek yazılı etiket noindex ve site haritası dışı
- [x] 19.8 Panelden düzenlenebilir bildirim metinleri (8 bildirim: konu/giriş/kapanış, yer tutucular, önizleme, deneme e-postası) + **e-posta Markdown enjeksiyonu düzeltildi**
- [x] 19.9 Ürün görseli: masaüstünde üzerine gelince 2× yakınlaştırma, tam ekran görüntüleyici (klavye, kaydırma, odak tuzağı, odak geri dönüşü), kütüphanesiz
- [x] 19.10 Müşteri için isteğe bağlı 2FA: Hesabım → Güvenlik (QR + elle anahtar, kodla onay, tek seferlik kurtarma kodları), girişte kod/kurtarma kodu ekranı, açma/kapatmada e-posta
- [x] 19.11 iyzico (SDK `AmountBaseRefund`, `/v2/payment/refund`) ve PayTR (`/odeme/iade`, resmî dokümandan) ile tam/kısmi iade; sipariş sayfası ve iade talebinden
- [x] 19.12 AVIF türevleri (`MEDIA_AVIF=auto`), `<picture>` ile WebP yedeği, doctor denetimi
- [x] 19.13 Larastan seviye 7 (89 bulgu düzeltildi) + CI'da `app/Domain` kapsam kapısı
- [x] 19.14 Tarayıcı testleri (`tests/e2e`, Playwright: misafir havale siparişi, galeri, giriş, gizli yollar; axe WCAG 2.1 AA 8 sayfa; masaüstü + mobil) — CI işi `e2e`; Lighthouse gecelik iş akışında (Faz 16)

## Faz 20 — Gelişmiş kurulum

> Ayrıntılı plan: [plans/faz-20-web-kurulum.md](plans/faz-20-web-kurulum.md) · Karar: K-087

- [x] 20.1 Kurulum durumu (`InstallState`), tek kullanımlık belirteç (`store:install-token`, yalnızca özeti saklanır, `INSTALL_TOKEN` alternatifi), kapı (kurulu sitede 404)
- [x] 20.2 Altyapı yokken çalışan kurulum: `/kurulum*` için dosya oturumu/önbellek (`UseInstallerRuntime`), yönlendirme tablosu sorgusu yok; `.env`/anahtar `store:install-token` ile
- [x] 20.3 `InstallRunner`: CLI, web ve API aynı adımları çalıştırır; ilerleme kaydı, kaldığı yerden devam
- [x] 20.4 Sihirbaz: karşılama/belirteç, gereksinimler (düzeltme komutlarıyla), veritabanı + Redis bağlantı testi, mağaza bilgileri
- [x] 20.5 Sihirbaz: tema seçimi, yönetici (güçlü parola, panel yolu), isteğe bağlılar (demo, kategori ağacı, SMTP + deneme e-postası, Turnstile)
- [x] 20.6 Adım adım kurulum ekranı (tekrar dene), tamamlandı ekranı (doctor uyarıları, parolasız install.json), kalıcı kilit
- [x] 20.7 `docs/install.schema.json`, `deploy/install.example.json`, `store:install --config / --dry-run / --json` (çıkış kodları 0/1/2)
- [x] 20.8 Kurulum API'si (`/kurulum/api/status|check|install`, Bearer), `docs/INSTALL.md`, `AGENTS.md`
- [x] 20.9 `deploy/provision-ubuntu.sh` (Ubuntu 24.04, tekrar çalıştırılabilir, `--dry-run`) — gerçek sunucuda deneme kullanıcıda
- [x] 20.10 Uçtan uca testler (web sihirbazı, API, CLI), tarayıcıda karşılama/gereksinimler/veritabanı ekranları, güvenlik incelemesi, dokümanlar

## Faz 21 — WordPress tarzı tema sistemi (v2)

> Ayrıntılı plan: [plans/faz-21-tema-sistemi-v2.md](plans/faz-21-tema-sistemi-v2.md) · Kararlar: K-085, K-086

- [x] 21.1 Kanca sistemi (action/filter, `@hook`, kanca kataloğu, çekirdek kanca noktaları)
- [x] 21.2 `theme.php` + `ThemeContext` (sınırlı PHP) + tema kod tarayıcı
- [x] 21.3 Şablon hiyerarşisi + panelden sayfa şablonu seçimi
- [x] 21.4 Menü konumları
- [x] 21.5 Blok altyapısı (`block.json`, şemadan form, görünürlük, önbellek) ve bölgeler (`@region`)
- [x] 21.6 Çekirdek blok kütüphanesi (slider, banner, bülten, ürün ızgarası, SSS, geri sayım…) + v1 bölümlerinin taşınması
- [x] 21.7 Panel "Görünüm" menüsü (temalar, özelleştir, bölgeler, menüler)
- [x] 21.8 Canlı önizleme (taslak ayarlar, başka temayı önizleme)
- [x] 21.9 Tema paketleri: `storage/app/themes`, derlenmiş varlıklar, zip yükleme (bayrak arkasında), alt tema oluşturma, ayar dışa/içe aktarma
- [x] 21.10 Kısa kodlar
- [x] 21.11 `make:theme`, `theme:list`, `theme:validate`, `theme:hooks`; ekran görüntüleri
- [x] 21.12 Yalnızca yeni sistemle yazılmış üçüncü örnek tema
- [x] 21.13 Dokümanlar (THEMES.md, HOOKS.md), güvenlik ve performans incelemesi

## Faz 22 — Eklenti sistemi

> Taslak plan: [plans/faz-22-eklenti-sistemi.md](plans/faz-22-eklenti-sistemi.md) · Karar: K-088 · Faz 21 kancalarının üzerine

- [x] 22.1 Manifest (`plugin.json`) + keşif (depo içi `plugins/`, kurulan `storage/app/plugins`) + etkin eklenti kaydı (`PluginSettings`), `booting` aşamasında yükleme, eklenti otomatik yükleyicisi (`Plugins\{Studly}\`)
- [x] 22.2 Yaşam döngüsü: etkinleştir (uyumluluk → kural denetimi → migration → izinler → `activate()`), devre dışı bırak, kaldır (`migrate:reset`, izin/ayar silme); bağımlılık ve çekirdek sürüm denetimi
- [x] 22.3 Genişleme noktaları: kancalar, kısa kodlar, olaylar, eklenti blokları, görünüm ad alanı, rotalar, panel köprüsü (`PluginPanelBridge`), ayar şeması (şifreli `secret`), izinler
- [x] 22.4 Panel **Ayarlar → Eklentiler** + güvenli mod (`PLUGINS_SAFE_MODE`, hata veren eklentiyi otomatik kapatma, yönetici bildirimi, `store:doctor` denetimleri)
- [x] 22.5 Paket yükleme (`PLUGINS_ALLOW_UPLOAD`, Süper Admin; ortak `PackageArchive` güvenlik hattı)
- [x] 22.6 Komutlar: `make:plugin`, `plugin:list`, `plugin:validate`, `plugin:enable`, `plugin:disable`, `plugin:uninstall`, `plugin:install`
- [x] 22.7 Örnek eklentiler (`whatsapp-destek`, `webhook`), dokümanlar (PLUGINS.md), güvenlik incelemesi

