# Mimari Karar Kayıtları

Durumlar: **Önerildi** (onay bekliyor) · **Kabul** · **Reddedildi** · **Değiştirildi**

---

### K-001 — Backend: Laravel
- **Durum:** Kabul (kullanıcı talebi)
- **Karar:** PHP 8.3+, Laravel güncel kararlı sürüm.

### K-002 — Yönetim paneli: Filament
- **Durum:** Kabul (2026-11-29)
- **Neden:** Laravel'e yerel, formlar/tablolar/yetki hazır, sade ve modern arayüz; geliştirme süresini ciddi kısaltır.
- **Alternatif:** Kendi panelimizi Inertia + Vue ile yazmak (daha esnek ama çok daha uzun sürer).

### K-003 — Mağaza önyüzü: Blade + Livewire + Alpine + Tailwind
- **Durum:** Kabul (2026-11-29)
- **Neden:** Sunucu tarafı render → SEO ve hız; tema = view klasörü olduğu için tema sistemi basit ve güçlü.
- **Alternatif:** Inertia/Vue veya headless (Next.js) — SEO ve tema değişimi daha karmaşık.

### K-004 — Çoklu site: tek kod tabanı, site başına ayrı kurulum ve veritabanı
- **Durum:** Kabul (2026-11-29)
- **Neden:** Veri izolasyonu, basit yedekleme, bir sitenin sorunu diğerini etkilemez. İleride tenancy'ye geçiş açık bırakılır.
- **Alternatif:** Baştan multi-tenant (tek kurulum, çok alan adı) — SaaS hedefi varsa tercih edilir.

### K-005 — Veritabanı: MySQL 8
- **Durum:** Kabul (2026-11-29)
- **Neden:** Türkiye'deki hosting/sunucu seçeneklerinde en yaygın. PostgreSQL de tam desteklenecek şekilde yazılır.

### K-006 — Para saklama: integer kuruş + Money value object
- **Durum:** Kabul
- **Neden:** Float yuvarlama hatalarını önlemek.

### K-007 — Ödeme: driver deseni; ilk sağlayıcılar iyzico ve PayTR
- **Durum:** Kabul (2026-11-29)
- **Neden:** Türkiye'de en yaygın sanal POS aracıları; arayüz sayesinde yenisi kolay eklenir.

### K-008 — Redis istemcisi: predis
- **Durum:** Kabul (2026-11-29)
- **Neden:** Homebrew PHP'de `phpredis` eklentisi yok; predis saf PHP, her ortamda çalışır. Yüksek trafikte `phpredis`'e geçmek tek satır (`REDIS_CLIENT`).

### K-009 — Node sürümü `.nvmrc` ile sabit (26)
- **Durum:** Kabul (2026-11-29)
- **Neden:** Vite 8, Node 20.19+ istiyor; makinedeki 20.15 yetersizdi. Tüm geliştiriciler ve CI aynı sürümü kullansın.

### K-010 — Testler ayrı MySQL veritabanında (`tesbih_test`)
- **Durum:** Kabul (2026-11-29)
- **Neden:** SQLite ile MySQL davranış farkları (JSON, kilitler, collation) canlıda sürpriz çıkarmasın.

### K-011 — Laravel iskeletindeki `CLAUDE.md` / `AGENTS.md` alınmadı
- **Durum:** Kabul (2026-11-29)
- **Neden:** Projeye özel `CLAUDE.md` kullanılıyor. İskelet dosyası Laravel Boost kurulumunu öneriyordu; Boost ayrı bir karar olarak değerlendirilecek (bkz. SKILLS.md).

### K-012 — Müşteriler ayrı `customers` tablosunda, `customer` guard ile
- **Durum:** Kabul (2026-11-29, kullanıcı onayı)
- **Karar:** `users` yalnızca yönetim paneli kullanıcıları (roller/yetkiler). Mağaza müşterileri `customers` tablosu ve ayrı `customer` auth guard'ı ile giriş yapar.
- **Neden:** Yönetici ve müşteri oturumları hiçbir koşulda karışmaz; müşteri hesabı ele geçirilse bile panele yetki sızmaz; KVKK silme/anonimleştirme müşteri verisinde bağımsız yapılır.
- **Etkisi:** Sepet, adres, sipariş, iade tablolarında `customer_id → customers`. Admin işlemleri (not yazan, onaylayan) `users`'a bağlı kalır. Faz 6 ve 8 planları güncellendi.

### K-013 — Filament 5.12 (Livewire 4)
- **Durum:** Kabul (2026-11-29)
- **Neden:** Kurulu Livewire 4 ile uyumlu güncel kararlı sürüm; yerleşik çok faktörlü doğrulama (TOTP + kurtarma kodları).

### K-014 — Ayar sayfaları eklentinin kaydetme akışını kullanır
- **Durum:** Kabul (2026-11-29)
- **Neden:** Ayar sınıfları iş mantığı taşımaz; "Filament yalnızca Action çağırır" ilkesine bilinçli istisna. Değişiklikler `SettingsSaved` ile denetim kaydına yazılır.

### K-015 — Yönetici IP izin listesi `.env`'de (`ADMIN_ALLOWED_IPS`)
- **Durum:** Kabul (2026-11-29)
- **Neden:** Panelden yanlış girilip herkesin kilitlenmesini önlemek.

### K-016 — Roller ve yetkiler kodda tek kaynak; Filament Shield yok
- **Durum:** Kabul (2026-11-29)
- **Karar:** `Roles`/`Permissions` enum'ları; panelde salt okunur matris. Her yöneticinin tek rolü olur. Yönetici ve Süper Admin rollerini yalnızca Süper Admin atar (plan önerisiyle ilerlendi; değiştirilebilir).

### K-017 — Yöneticiler silinmez, pasifleştirilir
- **Durum:** Kabul (2026-11-29)
- **Neden:** Denetim izinde "kim yaptı" bilgisi korunur.

### K-018 — Ürün/kategori adresi (slug) yalnızca Türkçe
- **Durum:** Kabul (2026-11-30, önerilen seçenekle ilerlendi)
- **Neden:** Tek benzersiz kolon, basit yönlendirme; ikinci dil açıldığında `/en/...` öneki ile aynı slug kullanılır. Ad/açıklama çevrilebilir (JSON).

### K-019 — Her üründe en az bir varyant; fiyat, stok, SKU varyantta
- **Durum:** Kabul (2026-11-30)
- **Neden:** Sepet ve sipariş her zaman varyanta bağlanır; varyantlı/varyantsız ürün için tek akış.

### K-020 — Stok yalnızca `RecordStockMovementAction` ile, yalnızca-ekleme hareket kaydı
- **Durum:** Kabul (2026-11-30)
- **Neden:** Satır kilidiyle yarış durumunu önler; her değişikliğin kim/neden/ne zaman bilgisi kalır. Hareket kayıtları değiştirilemez/silinemez.

### K-021 — Fiyat değişiklikleri `variant_price_history`'e yazılır
- **Durum:** Kabul (2026-11-30)
- **Neden:** Faz 13'teki "son 30 günün en düşük fiyatı" için veri bugünden birikir.

### K-022 — Kategori ağacı: `kalnoy/nestedset`
- **Durum:** Kabul (2026-11-30)
- **Neden:** Alt ağaç ve breadcrumb tek sorguda. Laravel 13 ile uyumlu (v7.0).

### K-023 — Zengin metin temizleme: `symfony/html-sanitizer`
- **Durum:** Kabul (2026-11-30)
- **Neden:** Aktif bakımlı, izinli etiket listesi; script, olay öznitelikleri ve `javascript:` bağlantıları atılır.

### K-024 — CSV içe aktarmada görseller URL'den indirilmez
- **Durum:** Kabul (2026-11-30, önerilen seçenekle ilerlendi)
- **Neden:** Sunucunun dış adreslere istek atması (SSRF) riskini baştan önlemek; görseller dosya olarak yüklenir.

### K-025 — Çevrilebilir alanlar dışarıya aktif dilde metin olarak verilir
- **Durum:** Kabul (2026-11-30)
- **Neden:** `HasLocalizedTranslations`: form doldurma ve JSON çıktısı aktif dili kullanır; tüm diller `getTranslations()` ile.

### K-026 — Tema manifest doğrulaması PHP'de (JSON Schema kütüphanesi yok)
- **Durum:** Kabul (2026-11-30)
- **Neden:** Kurallar az ve anlamsal (parent döngüsü, varsayılan ∈ seçenekler); ek bağımlılık gerekmedi. Geçersiz tema yerelde istisna, canlıda log + Sade'ye düşme.

### K-027 — Tema bileşenleri görünüm adıyla çözülür (`theme::components.*`)
- **Durum:** Kabul (2026-11-30)
- **Neden:** Anonim bileşen yolları Blade'de sıfırlanamıyor; ad alanı çözümlemesiyle tema değişince eski temanın bileşenleri araya girmez. Tema her istekte `ApplyTheme` ile uygulanır (Octane uyumlu).

### K-028 — Yazı tipleri kendi sunucumuzdan (@fontsource)
- **Durum:** Kabul (2026-11-30)
- **Neden:** Harici yazı tipi CDN'i yok (KVKK/çerez, hız, CSP). Tema yalnızca kendi zincirindeki yazı tiplerini seçtirebilir.

### K-029 — Mağaza hata sayfaları temadan
- **Durum:** Kabul (2026-11-30)
- **Neden:** Laravel hata görünüm yollarını render anında yeniden yazdığından `bootstrap/app.php`'de HTTP istisnaları `theme::errors.{kod}` ile işlenir; panel, Livewire ve JSON istekleri hariç.

### K-030 — Temalar modele değil veri sözleşmesine bağlanır
- **Durum:** Kabul (2026-11-30)
- **Neden:** `App\View\Data\ProductCard/ProductPage/Seo`: tema yazarı sorgu/iş kuralı bilmeden tasarım yapar; çekirdek değişince temalar kırılmaz.

### K-031 — İl listeden, ilçe şimdilik serbest metin
- **Durum:** Kabul (2026-11-30)
- **Neden:** İlçe/mahalle veri setinin kaynağı ve lisansı açık karar. 81 il sabit liste olarak eklendi (plaka = id); siparişte il/ilçe metin olarak kopyalanır, ileride veri seti eklenince geçiş kolay.

### K-032 — Stok sipariş anında düşülür, süreli rezervasyonla
- **Durum:** Kabul (2026-11-30)
- **Neden:** "Mevcut stok" tek kolon ve hızlı; ödeme gelmezse süre sonunda (varsayılan 30 dk) stok iade edilir, sipariş "payment_timeout" ile iptal olur.

### K-033 — Tek sayfa ödeme adımı
- **Durum:** Kabul (2026-11-30)
- **Neden:** Mobilde daha az adım; il/kargo/hediye paketi değişince toplam anında güncellenir. Adım adım akış tema seçeneği olarak ileride eklenebilir.

### K-034 — Ödeme yöntemi Faz 7'de; sipariş "ödeme bekleniyor" ile oluşur
- **Durum:** Kabul (2026-11-30)
- **Neden:** Faz 6'nın sorumluluğu sepet → sipariş; ödeme sağlayıcıları (iyzico, PayTR, havale, kapıda ödeme) Faz 7'de bu siparişe bağlanacak.

### K-035 — Ödeme oturumundaki adresler veritabanında şifreli
- **Durum:** Kabul (2026-11-30)
- **Neden:** Kişisel veri en aza; sipariş tamamlanmadan bırakılan oturumlarda da adres düz metin durmaz. Siparişteki TCKN da şifreli.

### K-036 — Sözleşme şablonları Blade değil, yer tutuculu metin
- **Durum:** Kabul (2026-11-30)
- **Neden:** Yönetici şablonu düzenlediğinde kod çalışamaz; tüm değerler kaçırılır. Önizleme ve kaydedilen metin aynı fonksiyondan çıkar, SHA-256 ile değişmezlik kanıtlanır.

### K-037 — Kart sağlayıcıları (iyzico, PayTR) doğrulanmadan yazılmaz
- **Durum:** Kabul (2026-11-30)
- **Neden:** Alan adları, imza formülleri ve tutar biçimleri resmi dokümandan doğrulanmalı ve mağaza test anahtarlarıyla denenmeli. Bu sürede kart akışı, yalnızca yerel/test ortamında kayıtlı imzalı bir test sağlayıcısıyla uçtan uca çalışır; canlıda bu sağlayıcı hiç yüklenmez.

### K-038 — "Ödendi"nin tek yolu `MarkPaymentSucceededAction`
- **Durum:** Kabul (2026-11-30)
- **Neden:** Tutar kontrolü, tek başarılı ödeme (DB benzersizliği), sipariş onayı ve stok taahhüdü tek yerde; sağlayıcı sürücüleri yalnızca doğrulanmış sonuç döndürür.

### K-039 — Kapıda ödemede sipariş doğrudan onaylı, stok taahhütlü
- **Durum:** Kabul (2026-11-30)
- **Neden:** Rezervasyon süresi yok; tahsilat teslimatta (panelde "Kapıda tahsil edildi"). 10.000 ₺ üzeri ve kapıda ödemeyi desteklemeyen kargolarda gizli.

### K-040 — Ödeme dönüşünde imzalı sipariş bağlantısı
- **Durum:** Kabul (2026-11-30)
- **Neden:** Sağlayıcıdan gelen çapraz site POST'unda oturum çerezi gelmez (SameSite=Lax); müşteri 7 gün geçerli imzalı bağlantıyla sipariş sayfasına döner.

### K-041 — iyzico ve PayTR birlikte; panelden seçilir
- **Durum:** Kabul (2026-11-30, kullanıcı isteği)
- **Karar:** İki sağlayıcı da hazır; "Kart ödeme sağlayıcısı" ayarıyla biri seçilir. Anahtarı girilmemiş sağlayıcı seçiliyse kartla ödeme ödeme adımında gizlenir.
- **Doğrulama:** iyzico resmi dokümanı + `iyzico/iyzipay-php` 2.0.64 kaynak kodu; PayTR dev.paytr.com iFrame API 1. ve 2. adım. Sandbox'ta teyit edilecekler: iyzico `paymentStatus` değerleri ("SUCCESS" varsayıldı; emin olunmayan durum başarılı sayılmaz), TCKN alınmadığında gönderilecek kimlik no (ayarlanabilir).

### K-042 — Sağlayıcı anahtarları şifreli ayar
- **Durum:** Kabul (2026-11-30)
- **Neden:** `spatie/laravel-settings` şifreli alanları; panel formuna asla geri gönderilmez, boş bırakılırsa mevcut değer korunur.

### K-043 — Sipariş durum makinesi kendi kodumuz (paket yok)
- **Durum:** Kabul (2026-11-30)
- **Neden:** Geçiş tablosu küçük ve aktör bazlı izin gerekiyor (`OrderStatus::transitions()`); paket bağımlılığı yerine tek Action (`TransitionOrderStatusAction`) satırı kilitler, geçişi doğrular ve geçmişi yazar. "İşleniyor" durumu kaldırıldı, yerine "Hazırlanıyor" ve "İncelemede" geldi.

### K-044 — Kargo takip bağlantıları panelden, yalnızca https şablonu
- **Durum:** Kabul (2026-11-30)
- **Neden:** Firmaların takip adresleri değişebilir ve doğrulanmadan koda gömülmemeli. Yönetici `{tracking}` içeren `https://` şablonu girer; takip no URL kodlanır; şablon yoksa bağlantı gösterilmez.

### K-045 — PDF kütüphanesi yerine yazdırılabilir HTML
- **Durum:** Kabul (2026-11-30)
- **Neden:** Sipariş özeti ve paketleme fişi tarayıcıdan "PDF olarak kaydet" ile yeterli; ek bağımlılık (dompdf/Chrome) gerekmiyor. Resmî fatura e-Arşiv entegratörüyle ayrıca yapılacak.

### K-046 — Para iadesi şimdilik elle; panelde kaydedilir
- **Durum:** Kabul (2026-11-30)
- **Neden:** iyzico/PayTR iade API'leri sandbox'ta doğrulanmadan otomatik iade yapılmaz. Yönetici iadeyi sağlayıcı panelinden yapar, tutarı iade talebinde kaydeder; sipariş ödeme durumu "kısmi iade / iade edildi" olur.

### K-047 — Misafir sipariş takibi: numara + e-posta → imzalı bağlantı
- **Durum:** Kabul (2026-11-30)
- **Neden:** Eşleşmeyen her durumda aynı hata mesajı (sipariş varlığı sızmaz), IP başına dakikada 5 / saatte 30 deneme. Başarılı eşleşmede 7 gün geçerli imzalı bağlantıya yönlendirilir; sayfayı açan tarayıcıya oturumda iptal/iade izni verilir.

### K-048 — Müşteri kimlik doğrulaması: Fortify + ayrı `customer` guard
- **Durum:** Kabul (2026-11-30)
- **Neden:** Personel (`web`, `users`, Filament) ile müşteri (`customer`, `customers`) oturumları ayrık; müşteri hesabı ele geçirilse bile panele yol yok. Fortify başsız olduğu için ekranlar temadan gelir; yalnızca müşteri tarafında yapılandırıldı.

### K-049 — Kayıtta "e-posta kullanılıyor" mesajı gösterilir
- **Durum:** Kabul (2026-11-30)
- **Neden:** Fortify kayıttan sonra kullanıcıyı oturuma alır; aynı e-postada "başarılı" görünmek ya yanlış hesaba giriş ya da karmaşık bir akış gerektirir. Hesap numaralandırması kayıt hız sınırı (5/saat/IP) ile sınırlandırıldı; giriş ve şifre sıfırlama e-postanın varlığını açığa çıkarmaz. Bot koruması Faz 14'te eklenecek.

### K-050 — Hesap silme: bekleme süreli anonimleştirme, siparişler korunur
- **Durum:** Kabul (2026-11-30) — süreler hukukçu teyidine bağlı
- **Neden:** Kişisel veriler (ad, e-posta, telefon, adresler, favoriler, şifre) silinir/anonimleşir; vergi ve ticari defter yükümlülükleri nedeniyle sipariş kayıtları (kopyalanmış fatura bilgisi) müşteri bağı koparılarak saklanır. Açık siparişte talep alınmaz.

### K-051 — Veri indirme anında JSON (kuyruk/ZIP yok)
- **Durum:** Kabul (2026-11-30)
- **Neden:** Veri hacmi küçük; şifre onayı + oturum sahibi kontrolüyle anında indirme, dosyayı sunucuda saklamaktan ve bağlantı sızıntısı riskinden daha güvenli. Büyürse kuyruklu üretime geçilir.

### K-052 — Misafir siparişleri yalnızca doğrulanmış e-postayla hesaba bağlanır
- **Durum:** Kabul (2026-11-30)
- **Neden:** Başkasının e-postasıyla kayıt olup onun siparişlerini görmeyi engeller. Panelden kapatılabilir (`claim_guest_orders`).

### K-053 — Kendi kampanya motorumuz; birleşmede "müşteri lehine en iyi seçim"
- **Durum:** Kabul (2026-11-30)
- **Neden:** Hazır paketler float veya kendi para tipini kullanıyor, KDV'li satır dağıtımı ve birleşme kuralları yok. Motor saf (DB/zaman yok) ve tamsayı kuruşla çalışır; rastgele sepetlerle değişmezleri test edilir. Birleşebilir kurallar öncelik sırasıyla kalan tutara uygulanır; "tek başına" kurallar ayrı hesaplanıp müşteri lehine en yüksek seçenek seçilir (yanlış öncelik girilse bile müşteri aleyhine sonuç çıkmaz).

### K-054 — Kupon kullanımı yalnızca sipariş anında, kilit altında
- **Durum:** Kabul (2026-11-30)
- **Neden:** Sepette kupon yalnızca kaydedilir; limit kontrolü ve sayaç artışı sipariş transaction'ında `lockForUpdate` ile (tek kullanımlık kupon iki siparişte kullanılamaz). İptal ve ödeme zaman aşımında kullanım hakkı geri verilir. İadede (RMA) kupon hakkı geri verilmez.

### K-055 — İndirim KDV dahil tutardan düşülür, KDV indirimli tutar üzerinden
- **Durum:** Kabul (2026-11-30) — faturada iskonto gösterimi e-Arşiv entegratörüyle teyit edilecek
- **Neden:** Sepet ve kupon indirimleri satırlara oransal dağıtılır; her satırın (ve kargonun) KDV'si indirim sonrası tutardan hesaplanır. Böylece karışık KDV oranlı sepetlerde ve kısmi iadede tutarlar doğru kalır.

### K-056 — Ücretsiz kargo eşiği indirim öncesi ara toplamla karşılaştırılır
- **Durum:** Kabul (2026-11-30) — değiştirilebilir (ACIK-KARARLAR)
- **Neden:** Kargo yöntemlerinin "X ₺ üzeri ücretsiz" eşiği Faz 6'daki gibi indirim öncesi ara toplama bakar; kampanya olarak ücretsiz kargo ayrıca tanımlanabilir.

### K-057 — SEO meta ve sitemap için paket yok
- **Durum:** Kabul (2026-11-30)
- **Neden:** Mevcut `Seo` veri nesnesi ve tema layout'u yeterli; sitemap ve Merchant beslemesi `XMLWriter` ile akış halinde üretilir (büyük katalogda bellek dostu). `spatie/laravel-sitemap` ve `spatie/schema-org` gerekirse sonra eklenebilir.

### K-058 — Yönlendirmeler yalnızca 404'te, adres değişince otomatik
- **Durum:** Kabul (2026-11-30)
- **Neden:** Genel ara katman yalnızca bulunamayan GET isteklerinde tabloya bakar (canlı sayfalar asla ele geçirilmez, normal istek maliyeti yok). Slug değişince eski → yeni 301 kaydı otomatik; zincirler yeni hedefe çevrilir, döngü oluşturan kayıt silinir.

### K-059 — Ölçüm/reklam etiketleri yalnızca açık onayla
- **Durum:** Kabul (2026-11-30) — hukukçu teyidi Faz 13
- **Neden:** GA4/GTM/Pixel betikleri `cookie_consent` çerezinde onay yoksa hiç yüklenmez; kimlikler biçim doğrulamasından geçer (panelden betik enjeksiyonu engellenir). Çerez şifrelenmez çünkü bandı tarayıcı yazar ve kişisel veri içermez.

### K-060 — Bülten çift onaylı; yanıt herkese aynı
- **Durum:** Kabul (2026-11-30)
- **Neden:** Başkası adına abonelik ve liste sızıntısı engellenir; onay kaydı Faz 13'te İYS'ye bağlanacak.

### K-061 — Bildirimler olaylara bağlı, tek sağlayıcıdan
- **Durum:** Kabul (2026-11-30)
- **Neden:** Sipariş/ödeme/iade Action'ları yalnızca olay yayar (`OrderPlaced`, `OrderStatusChanged`, `ReturnStatusChanged`, `PaymentNeedsReview`, stok olayları); hangi bildirimin kime gideceği `NotificationServiceProvider`'da. Bildirimler kuyrukta ve `afterCommit` — geri alınan işlem e-posta göndermez.

### K-062 — E-posta şablonları Blade'de; DB'de yalnızca açma/kapama ve alt bilgi
- **Durum:** Kabul (2026-11-30)
- **Neden:** Tam şablonun veritabanında tutulması XSS ve bozuk şablon riski taşır. Metin blokları düzenleme ileride beyaz listeli yer tutucularla eklenecek.

### K-063 — Terk edilmiş sepet hatırlatması ticari ileti sayılır
- **Durum:** Kabul (2026-11-30) — hukukçu teyidi bekliyor
- **Neden:** İhtiyatlı yaklaşım: yalnızca açık ticari ileti izni olanlara (hesapta izin veya onaylı bülten aboneliği), sepet başına bir kez; varsayılan kapalı.

### K-064 — SMS sağlayıcıları resmi dokümanla doğrulanmadan eklenmez
- **Durum:** Kabul (2026-11-30)
- **Neden:** Netgsm REST v2 resmi dokümandan okunarak yazıldı (bilgilendirme iletisi `iysfilter: 0`). İleti Merkezi dokümanı doğrulanınca eklenecek. Kimlik bilgileri şifreli ayar.

### K-065 — Gönderim kaydında alıcı maskeli
- **Durum:** Kabul (2026-11-30)
- **Neden:** KVKK veri minimizasyonu: kayıtta tam e-posta/telefon tutulmaz; sorun araştırmak için sipariş ilişkisi ve maskeli alıcı yeterli.

### K-066 — Yazılım hukuki metin üretmez
- **Durum:** Kabul (2026-11-30)
- **Neden:** Yanıltıcı/eksik metin riski. Yalnızca başlıklı taslak iskeletler gelir; içerik hukukçu tarafından girilir ve panelden yayınlanır. Yayınlanmamış metin mağazada görünmez. (Faz 6'daki sözleşme şablonları "örnek taslak" uyarısı taşır.)

### K-067 — Yayınlanmış yasal metin ve rıza kayıtları değişmez
- **Durum:** Kabul (2026-11-30)
- **Neden:** İspat yükü veri sorumlusundadır. Yayınlanan sürüm model düzeyinde kilitli (içerik özeti saklanır), düzenleme yeni sürüm açar; rıza kayıtları yalnızca eklenir, geri çekme yeni kayıttır ve gösterilen metin sürümüne bağlanır.

### K-068 — Çerez bandı kendi bileşenimiz
- **Durum:** Kabul (2026-11-30)
- **Neden:** Hazır paketlerde kategori/"Reddet"/rıza kaydı/sürüm eksik. Karar sunucuda okunur (`Consent`), politika yeni sürüme geçince onay yeniden istenir; tam sayfa önbellek (Faz 15) için bant istemcide gösterilecek şekilde uyarlanabilir.

### K-069 — İYS için şimdilik kayıt + CSV; API sonra
- **Durum:** Kabul (2026-11-30)
- **Neden:** İYS API dokümanı ve hesap bilgisi doğrulanmadan entegrasyon yazılmaz (K-064 ile aynı ilke). Ticari ileti izinleri "bildirilecek" işaretlenir; panelden izinli adresler dışa aktarılır.

### K-070 — "Son 30 günün en düşük fiyatı" fiyat geçmişinden
- **Durum:** Kabul (2026-11-30) — yöntem hukukçu teyidine bağlı
- **Neden:** İndirimin başladığı andan (planlı başlangıç ya da indirimli fiyatın girildiği kayıt) önceki 30 günde uygulanan en düşük fiyat, fiyat geçmişi tablosundan hesaplanır ve KDV dahil gösterilir.

### K-071 — CSP kendi ara katmanımızla, nonce tabanlı; panel ayrı
- **Durum:** Kabul (2026-11-30)
- **Neden:** Vite, Livewire ve tema stilleri zaten `Vite::cspNonce()` okuyor; paket gerekmedi. Livewire ile gelen Alpine standart sürümü ifadeleri değerlendirdiği için `'unsafe-eval'` gerekli (Alpine CSP sürümüne geçiş: ACIK-KARARLAR). Filament paneli satır içi betik kullandığından panelde yalnızca çerçeveleme/eklenti/form sınırları uygulanır. `'strict-dynamic'` kullanılmadı: GTM'nin yüklediği keyfi etiketler otomatik izin almasın.

### K-072 — Turnstile kendi doğrulayıcımızla, kapalı-güvenli
- **Durum:** Kabul (2026-11-30)
- **Neden:** Tek HTTP çağrısı (resmi doküman), paket gerekmez; reCAPTCHA'nın aksine çerez/izleme yükü yok. Cloudflare'e ulaşılamazsa form reddedilir (hız sınırları ayrıca var). Anahtarlar girilmeden kapalı.

### K-073 — Yedekte kod ve `.env` yok; şifreli ve uzak hedefli
- **Durum:** Kabul (2026-11-30)
- **Neden:** Kod git'te; yedek veritabanı + yüklenen medya + siteye özel dosyalar. Arşiv AES ile şifrelenir (`BACKUP_ARCHIVE_PASSWORD` yedekten ayrı saklanır); canlıda en az bir uzak disk zorunlu.

### K-074 — Önce ölç: ek sorgu önbelleği yok
- **Durum:** Kabul (2026-11-30)
- **Neden:** Sayfalar 7–24 indeksli sorgu ve ~10–33 ms sunucu süresinde; ürün listesi/ürün sayfası önbelleği birkaç ms kazandırıp geçersiz kılma karmaşıklığı ve bayat fiyat/stok riski getirir. Sorgu bütçesi testleri regresyonu yakalar; trafik arttığında yeniden ölçülür.

### K-075 — Mağazada yalnızca Alpine; Livewire panelde
- **Durum:** Kabul (2026-11-30)
- **Neden:** Mağaza temaları Livewire bileşeni kullanmıyor; Livewire paketi yalnızca Alpine için yükleniyordu (gzip 84 KB). Alpine ayrı paket (15,6 KB). Temalar Livewire'a dayanmamalı; gerekirse sayfaya özel yüklenir (THEMES.md).

### K-076 — Misafir tam sayfa önbelleği ertelendi
- **Durum:** Kabul (2026-11-30)
- **Neden:** Her sayfada kişiye özel parçalar var (CSRF belirteci, CSP nonce'u, sepet sayısı, çerez bandı durumu); yanlış kullanıcıya içerik gösterme riski ~30 ms'lik kazançtan büyük. Gerekirse `spatie/laravel-responsecache` + nonce/CSRF değiştiricileri ve sepet sayısının istemcide doldurulmasıyla eklenecek.

### K-077 — Larastan seviye 6; ayar sınıflarında `@phpstan-var`
- **Durum:** Kabul (2026-11-30)
- **Neden:** Seviye 6 temiz; seviye 7'ye geçiş ayrı iş (~108 bulgu). spatie/laravel-settings özellik `@var` belgesini tip dönüşümü için çözümler ve dizi biçimli tiplerde hata verir; PHPStan'a ayrıntılı tip `@phpstan-var` ile verilir.

### K-078 — CI GitHub Actions; yerel `composer ci` aynı komutlar
- **Durum:** Kabul (2026-11-30)
- **Neden:** Tek kaynaktan kalite kapıları: biçim, Rector, statik analiz, testler (PHP 8.5/8.6, MySQL, paralel), ön yüz, bağımlılık ve gizli anahtar taraması; gecelik Lighthouse. Paralel test yalnızca CI'da (yerel kullanıcıda veritabanı oluşturma yetkisi yok).

### K-079 — Tarayıcı testleri ertelendi
- **Durum:** Kabul (2026-11-30)
- **Neden:** Pest Browser (Playwright) tarayıcı ikili dosyalarının indirilmesini gerektiriyor; bu ortamda izinle yapılacak. Kritik kullanıcı yolları HTTP düzeyinde uçtan uca testlerle ve fazlardaki elle tarayıcı denemeleriyle kapsanıyor.

### K-080 — Site izolasyonu `STORE_CODE` ile; kurulum `store:install`, denetim `store:doctor`
- **Durum:** Kabul (2026-12-01)
- **Neden:** Her site ayrı kurulum ve veritabanı (K-004); aynı sunucuda/Redis'te çakışmayı önlemek için önbellek, Redis, oturum çerezi ve Horizon önekleri site kodundan türetilir (görünen ad değişse de anahtarlar değişmez). Kurulum ve yayın öncesi denetim komutla tekrarlanabilir; canlıda engeller dağıtımı durdurur.

### K-081 — Dağıtım: atomik sürüm klasörü + halka bazlı GitHub iş akışı; Docker ertelendi
- **Durum:** Kabul (2026-12-01)
- **Neden:** Forge/Ploi'nin sıfır kesintili düzeniyle aynı yapı; panel olmadan da `deploy/deploy.sh` ile çalışır. Çekirdek güncellemesi önce pilot siteye, sağlık kontrolü geçerse diğerlerine; başarısızlıkta otomatik geri alma. Docker/Kamal Octane kararı ve site sayısı artınca yeniden değerlendirilecek.

### K-082 — Tek kurulumda çok mağaza (tenancy) şimdilik yok
- **Durum:** Kabul (2026-12-01)
- **Neden:** Az sayıda sitede ayrı kurulum daha basit ve güvenli (veri tam ayrık, bağımsız güncelleme). `stancl/tenancy` geçiş yolu DEPLOY.md'de.

### K-083 — Katalog yükleme CLI'dan, SKU kimlikli ve "boş hücre = koru"
- **Durum:** Kabul (2026-12-01)
- **Neden:** İlk yüklemede yüzlerce ürün Excel'den gelir; panel içe aktarıcısı (Filament Import) kuyruk + dosya yükleme yüzeyi ekler. CLI aracı aynı Action'ları (`SaveProductAction`, `SyncProductAttributesAction`) kullanır, deneme kipiyle hatalar yazmadan görülür. Boş hücrenin değeri silmemesi kısmi dosyalarla (yalnızca `sku;price`) güvenli toplu fiyat güncellemesini mümkün kılar. Kategori/özellik değerleri otomatik oluşturulmaz (yazım hatası çöp kayıt üretmesin). Panelden içe/dışa aktarma ihtiyaç olursa aynı Action üzerine eklenir.

### K-084 — Geri yükleme tatbikatı uygulamanın parçası
- **Durum:** Kabul (2026-12-01)
- **Neden:** Denenmemiş yedek yedek sayılmaz. Aylık otomatik doğrulama (indir + çöz + döküm denetimi) parola/arşiv bozulmasını erken yakalar; tam yükleme yalnızca ayrı, boş bir veritabanına yapılır ve canlı veritabanı adı reddedilir. Sonuç `store:doctor`'da görünür.

### K-085 — Temalarda sınırlı PHP: yalnızca `theme.php` + `ThemeContext`
- **Durum:** Kabul (2026-12-01, kullanıcı kararı)
- **Seçenekler:** tam PHP (WordPress `functions.php`) / sınırlı PHP / yalnızca bildirimsel (JSON + Blade).
- **Karar:** Sınırlı PHP. Tema; kanca, view composer, blok, kısa kod ve menü konumu kaydını `ThemeContext` üzerinden yapar. Veritabanı, Action, dış istek, dosya yazma ve kabuk çağrıları kod tarayıcıyla (mimari testi + paket yükleme) yasaklanır. "Temalar iş mantığı içermez" ilkesi korunur; CLAUDE.md buna göre güncellendi.

### K-086 — Panelden zip ile tema yükleme var, varsayılan kapalı
- **Durum:** Kabul (2026-12-01, kullanıcı kararı)
- **Neden:** Blade dosyası PHP'ye derlenir; tema yüklemek sunucuda kod çalıştırmak demektir. Yalnızca Süper Admin, yalnızca `.env` `THEMES_ALLOW_UPLOAD=true` iken; paket doğrulama + kod tarayıcı; yüklenen temalar dağıtımda kaybolmasın diye `storage/app/themes`.

### K-087 — Web kurulumcusu tek kullanımlık belirteçle açılır
- **Durum:** Kabul (2026-12-01, kullanıcı kararı)
- **Neden:** "İlk gelen kurar" modeli, yeni açılmış sunucunun ele geçirilmesine açıktır. Belirteç `store:install-token` (yalnızca özeti saklanır) veya `INSTALL_TOKEN`; kurulumdan sonra tüm kurulum yolları kalıcı 404.

### K-088 — Eklenti sistemi ayrı faz (Faz 22), tema kancalarının üzerine
- **Durum:** Kabul (2026-12-01, kullanıcı kararı)
- **Neden:** Kanca altyapısı Faz 21'de olgunlaşır; eklentiler iş mantığı içerebildiği için (migration, panel, sürücü) ayrı yaşam döngüsü ve güvenli mod gerektirir.

### K-089 — Kampanya rozeti gerçeğin alt kümesidir
- **Durum:** Kabul (2026-12-01)
- **Neden:** Ürün üzerinde gösterilen ama sepette uygulanmayan indirim tüketici mevzuatı açısından yanıltıcı reklamdır. Rozet yalnızca motorun kesin uygulayacağı durumda gösterilir: otomatik kampanya + ürünün kendisi, markası veya **birincil** kategorisi kapsamda (birincil kategori her zaman ürün kategorilerinde) + "indirimli ürünler hariç" kuralına uygunluk. Ek kategoriden gelen kapsam rozetsiz kalabilir (eksik gösterim kabul, fazla gösterim kabul değil). Rozette üstü çizili fiyat yok; indirim sepette hesaplanır.

### K-090 — Sağlayıcı iadesi: iki aşamalı kayıt, sipariş durumundan bağımsız
- **Durum:** Kabul (2026-12-01)
- **Neden:** Para iadesi geri alınamaz ve ağ hatasına açıktır. Önce kilit altında `pending` kayıt (tutar üst sınırı ve tek bekleyen iade), sonra kilit dışında sağlayıcı çağrısı, sonra sonuç kaydı. Belirsiz durumda (zaman aşımı) iade yapılmamış sayılır ve yönetici sağlayıcı panelinden doğrular — otomatik yeniden deneme çift iade riski taşır. Sipariş/iade talebi durumu ayrı eylemlerde kalır; iade talebinde para iadesi başarısızsa talep kapanmaz.

### K-091 — Kurulum: tek adım motoru, üç giriş; durum dosyada
- **Durum:** Kabul (2026-12-01)
- **Neden:** CLI, web sihirbazı ve kurulum API'si aynı `InstallRunner` adımlarını çalıştırır; davranış tek yerde test edilir. Kurulum durumu (belirteç özeti, kilit, ilerleme) dosyada tutulur çünkü veritabanı henüz yokken de okunmalıdır. Web akışında her adım ayrı istek (zaman aşımı yok, yarıda kalınca devam). Kurulum yollarında Redis/veritabanına bağlı oturum ve önbellek sürücüleri dosyaya çevrilir. Veritabanı/SMTP parolaları yalnızca `.env`'e yazılır; yönetici parolası oturumda şifreli durur ve kurulum bitince silinir. Yönetici "şifre belirle" bağlantısı yeni panel yolu ve `.env`'deki anahtarla imzalanır (çalışan süreç eski yolu/anahtarı bilir).


### K-092 — Eklentiler güvenilir koddur; panelden yükleme = kod dağıtımı
- **Durum:** Kabul (2026-12-01)
- **Neden:** Eklentiler (temalardan farklı olarak) iş mantığı, migration, panel kaynağı ve olay dinleyicisi içerir; PHP'yi süreç içinde güvenli biçimde kum havuzuna almak mümkün değil. Bu yüzden eklenti kodu **tam yetkili** kabul edilir: zip yükleme varsayılan kapalı (`PLUGINS_ALLOW_UPLOAD`), yalnızca Süper Admin; etkinleştirme/kaldırma da yalnızca Süper Admin. `PluginValidator` bir kum havuzu değil, mimari kuralların (tablo öneki `plg_{slug}_`, çekirdek tabloya ve ham SQL'e dokunmama, `env()` yok) otomatik incelemesidir. Ad alanı `Plugins\{Studly}\` ile sınırlı; eklenti otomatik yükleyicisi çekirdek sınıfları gölgeleyemez. Paketler temalarla aynı zip güvenlik hattından geçer (`PackageArchive`).

### K-093 — Eklenti durumu ayarlarda, yükleme `booting` aşamasında, hata = otomatik kapatma
- **Durum:** Kabul (2026-12-01)
- **Neden:** Etkin liste çok sunuculu kurulumda ortak olmalı → `PluginSettings` (veritabanı, önbellekli); dosya durumu sunucular arasında ayrışırdı. Eklenti sağlayıcıları `booting` geri çağrısında kaydedilir: tüm çekirdek sağlayıcılar kayıtlı, hiçbiri boot olmamış — eklentinin `boot()`'u normal sırada çalışır ve Filament paneli (tembel kurulur) eklenti kaynaklarını görür. Yüklenirken ya da `boot`'ta hata veren, uyumsuz hâle gelen eklenti **otomatik kapatılır**, nedeni kaydedilir ve yöneticilere bildirilir; site çalışmaya devam eder. Ölümcül hata (bellek, sözdizimi dışı) için `PLUGINS_SAFE_MODE=true` ve `php artisan plugin:disable`. Kanca dinleyicisi hatası yalnızca o dinleyiciyi atlar (çekirdek dinleyicilerin hataları gizlenmez). Etkinleştirme/kaldırma tek kilit altında; migration'lar yalnızca eklentinin klasöründen (`--path`).
