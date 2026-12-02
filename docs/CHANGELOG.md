# Geliştirme Kaydı

Yapılan geliştirmeler en yeni üstte olacak şekilde tarihli olarak kaydedilir.

---

## 2026-12-01 — Faz 22: Eklenti (plugin) sistemi

- **Eklenti altyapısı (22.1–22.3, K-092, K-093):** `plugins/{slug}` (depo içi) ve `storage/app/plugins/{slug}` (kurulan); `plugin.json` (sürüm, `requires.core`/`requires.plugins`, izinler, ayar şeması); `AbstractPlugin` (ServiceProvider): görünümler `plugin-{slug}::`, JSON çeviri, migration, `routes/web.php`, `action()/filter()/shortcode()/view()/setting()`, `panel()` ile Filament kaynakları, `activate/deactivate/uninstall` kancaları. Etkin eklentiler `booting` aşamasında bağımlılık sırasıyla yüklenir; eklenti blokları bölgelerde kullanılabilir; yeni panel grubu **Eklentiler**.
- **Yaşam döngüsü (Action'lar):** `ActivatePluginAction` (uyumluluk → kural denetimi → yalnızca eklentinin migration'ları → `plugin.{slug}.*` izinleri → yükleme; kilit altında), `DeactivatePluginAction` (bağlı eklenti varsa reddeder, veri korunur), `UninstallPluginAction` (tablolar/izinler/ayarlar silinir), `UpdatePluginSettingsAction` (şemadan temizleme, `secret` şifreli).
- **Güvenli mod (22.4):** yüklenirken/boot'ta hata veren ya da uyumsuz eklenti otomatik kapatılır, neden kaydedilir, yöneticilere bildirim gider; `PLUGINS_SAFE_MODE=true` hiçbir eklentiyi yüklemez. Tema/eklenti kanca dinleyicisinin hatası artık yalnızca o dinleyiciyi atlar (sayfa düşmez). `store:doctor`: güvenli mod, kapatılan eklentiler, geçersiz manifestler, açık kod yükleme bayrakları.
- **Panel — Ayarlar → Eklentiler:** liste (durum, uyumsuzluk/hata nedeni, bağımlılıklar), etkinleştir/devre dışı bırak/kaldır (Süper Admin), şemadan üretilen ayar formu, zip yükleme (`PLUGINS_ALLOW_UPLOAD`, Süper Admin).
- **Paketler (22.5):** tema ve eklenti zip'leri tek güvenlik hattından geçer (`PackageArchive`; `ThemePackages` buna taşındı, davranış aynı).
- **Komutlar (22.6):** `make:plugin [--migration]`, `plugin:list`, `plugin:validate`, `plugin:enable`, `plugin:disable`, `plugin:uninstall`, `plugin:install`.
- **Örnek eklentiler (22.7):** `whatsapp-destek` (köşe düğmesi, ürün sayfasında "Bu ürünü sorun", `whatsapp-iletisim` bloğu) ve `webhook` (sipariş/ödeme olaylarını HMAC imzalı JSON ile gönderir, `plg_webhook_deliveries` kaydı, 3 deneme, SSRF koruması ve IP sabitleme, kişisel veri göndermez, panelde gönderim listesi ve izin).
- **Ortak alan formu:** blok ve eklenti ayar formları tek `SchemaFields` üreticisini kullanır.
- **Dokümanlar:** yeni **`docs/PLUGINS.md`**; ARCHITECTURE (tema/eklenti katmanı), DECISIONS (K-092, K-093), SECURITY (Faz 22 incelemesi), PERFORMANCE, DEPLOY, THEMES; plan belgesinde taslaktan farklar (ödeme dışı sürücü kayıt API'leri yapılmadı).
- **Tarayıcıda:** panelde WhatsApp eklentisinin ayarı kaydedilip etkinleştirildi, mağazada düğme görüldü; webhook etkinleştirilince "Eklentiler → Webhook gönderimleri" sayfası açıldı. Ardından iki eklenti kaldırılarak yerel veritabanı eski hâline döndürüldü.
- **Testler:** `tests/Feature/Plugins/` — keşif ve geçersiz manifest, etkinleştir/kanca/izin/kapat/kaldır, sonraki istekte yükleme ve güvenli mod, şifreli ayar ve beyaz liste, bağımlılık/çekirdek sürümü, hata veren eklentinin otomatik kapatılması ve bildirim, gerçek migration ve geri alma (ayrı bağlantıda), çekirdek tabloya dokunan migration reddi, zip paketleri, `make:plugin` iskeleti, panel yetkileri; iki örnek eklentinin uçtan uca testi (gerçek ödeme akışıyla imzalı webhook).

---

## 2026-12-01 — Faz 21: WordPress tarzı tema sistemi (v2)

- **Kancalar (21.1):** `Hooks` servisi (eylem/süzgeç, öncelik, kaynak), `@hook` yönergesi, `hook_filter()`, belgeli katalog (`HookCatalog`, yeni **`docs/HOOKS.md`**): Sade'de 19 eylem noktası, 4 süzgeç. Düz metin çıktısı kaçışlanır; `product.card` süzgeci fiyat/stok değiştirirse yok sayılır.
- **Sınırlı tema PHP'si (21.2, K-085):** `theme.php` + `ThemeContext` (action/filter/composer/shortcode); zincir boyunca yüklenir, tema değişince temizlenir. `ThemeCodeScanner` iş mantığı, yazma, ağ, dosya, kabuk kodunu reddeder (çekirdek temalar testte taranır).
- **Şablon hiyerarşisi ve menüler (21.3–21.4):** ürün/kategori/marka/sayfa/yazı için `templates/*-{slug}` adayları; panelde sayfa şablonu seçimi (`theme.json` `templates`); menü konumları (`menus`) ve `theme_menu()`.
- **Bölgeler ve bloklar (21.5–21.7):** `@region`, `block.json` şemasından panel formu, blok başına görünürlük (cihaz/kitle/tarih) ve önbellek; 15 çekirdek blok (slider, banner, ürün ızgarası, SSS, geri sayım, video…); **Ayarlar → Bölgeler** sürükle-bırak; v1 ana sayfa düzeni `home` bölgesine taşındı (geriye uyumlu).
- **Canlı önizleme (21.8):** kaydedilmemiş ayarlar ya da başka tema, yalnızca başlatan yöneticiye imzalı bağlantıyla; `noindex`, önizleme çubuğu.
- **Tema paketleri (21.9, K-086):** **Ayarlar → Temalar** galerisi; `storage/app/themes` kurulu temalar, derlenmiş CSS (`assets.dist`) ve `/tema-varlik` ucu; zip yükleme (varsayılan kapalı, Süper Admin; yol geçişi/sembolik bağlantı/uzantı/sürüm denetimi + kod taraması); alt tema oluşturma, zip indirme, ayar dışa/içe aktarma.
- **Kısa kodlar (21.10):** `[urunler …]`, `[buton …]`; temalar `$theme->shortcode()` ile ekler; içerik sayfası ve blog yazısında.
- **Komutlar (21.11):** `make:theme`, `theme:list`, `theme:validate`, `theme:hooks`, `theme:package`, `theme:install`.
- **Örnek tema Kehribar (21.12):** yalnızca v2 ile — kendi bloğu (`hero-split`), bölge (`announcement_bar`), kanca (taksit ipucu), süzgeç, menü konumu, `landing` sayfa şablonu, `[vurgu]` kısa kodu.
- **Dokümanlar (21.13):** `THEMES.md` v2'ye göre yeniden yazıldı (WordPress karşılık tablosu), `HOOKS.md`, SECURITY'de tema bölümü.
- **Statik analiz:** Faz 21 kodundaki 19 Larastan bulgusu kök nedeninden düzeltildi (bölge verisi tipi, panel form durumu, görünüm adı tipi); bastırma yok.
- **Testler:** `tests/Feature/Theme/` — kancalar, kod tarayıcı, şablon hiyerarşisi, bloklar, önizleme, kısa kodlar, paketler (düşmanca zipler dâhil), Kehribar uçtan uca.

---

## 2026-12-01 — Faz 20: Gelişmiş kurulum (web sihirbazı, install.json, kurulum API'si)

- **Web sihirbazı `/kurulum`** (temadan bağımsız, kendi CSS'i): belirteçle giriş → sistem gereksinimleri (eksik için kopyalanabilir düzeltme komutu) → veritabanı (bağlantı denemesi, isteğe bağlı oluşturma, dolu veritabanı uyarısı) ve Redis (dene ya da dosya/veritabanı sürücülerine düş) → mağaza bilgileri (addan site kodu/önek önerisi) → tema → yönetici (12+ karakter güçlü parola, tahmin edilmesi zor panel yolu) → isteğe bağlılar (demo, kategori ağacı, SMTP + deneme e-postası, Turnstile) → kurulum (adım adım, "Tekrar dene") → tamamlandı (panel adresi, `store:doctor` uyarıları, parolasız `install.json`).
- **Güvenlik (K-087):** `php artisan store:install-token` (bir kez gösterilir; diskte özet; `.env`/anahtar yoksa oluşturur) ya da `INSTALL_TOKEN`; kurulu sitede her şey 404; kurulumda `.env`'e yalnızca doğrulanmış değerler.
- **Ortak adım motoru `InstallRunner` (K-091):** `store:install` (etkileşimli), sihirbaz ve API aynı adımları çalıştırır; ilerleme kaydedilir, yarıda kalan kurulum sürer; bitişte kalıcı kilit.
- **Yapay zekâ / betik:** `store:install --config=install.json [--dry-run] [--json]` (şema `docs/install.schema.json`, örnek `deploy/install.example.json`, parolalar `*_env` ile ortamdan; çıkış kodları 0/1/2), kurulum API'si `GET /kurulum/api/status`, `POST /kurulum/api/check`, `POST /kurulum/api/install` (Bearer, JSON). Yeni **`docs/INSTALL.md`** ve kökte **`AGENTS.md`**.
- **Sunucu hazırlama:** `deploy/provision-ubuntu.sh` — nginx, PHP-FPM, Composer (imza doğrulamalı), Node (nvm), MySQL (rastgele parolalı ayrı kullanıcı, `/root/{site}-credentials`), Redis (yalnızca yerel), supervisor/Horizon, cron, ufw, isteğe bağlı certbot; `--dry-run`.
- **Bulunan ve düzeltilen hatalar:** (1) yönetici "şifre belirle" bağlantısı çalışan panelin ESKİ yolu ve (ilk kurulumda) henüz yüklenmemiş anahtarla imzalanıyordu — yeni yol ve `.env` anahtarıyla imzalanıyor, Laravel'in imza doğrulamasıyla test edildi (Faz 17 CLI kurulumunu da etkiliyordu); (2) kurulum testleri projenin `storage/`'ına kilit dosyası yazıyordu → test başına geçici klasör; (3) kurulum yollarındaki 404'te yönlendirme tablosu sorgusu veritabanı yokken hata verebilirdi.
- **Doctor:** "Kurulum sihirbazı kapalı" (belirteç/`INSTALL_TOKEN` kaldıysa uyarı).
- **Geliştirme sırasında olay (giderildi):** `store:install --config` adımları `--env-file` yerine proje `.env`'ine yazıyordu; CLI testi yerel `.env`'deki `APP_NAME`, `APP_URL`, `STORE_CODE`, `STORE_ORDER_PREFIX`, `ADMIN_PATH` değerlerini değiştirdi. Değerler eski hâline döndürüldü (gizli değerlere dokunulmamıştı), hata düzeltildi ve kurulum testlerine "gerçek `.env` değişmemeli" denetimi eklendi.
- **Testler:** 6 yeni (kapı ve 404'ler, belirteç deneme sınırı ve adım sırası, sihirbazla uçtan uca kurulum — parolanın oturumda düz metin olmaması, install.json'da parola olmaması dâhil —, API ile kurulum, CLI `--config` deneme/gerçek/hatalı girdi, imzalı bağlantı doğrulaması).
- **Tarayıcıda:** test veritabanına bağlı ayrı sunucuyla karşılama, belirteç, gereksinimler ve veritabanı (hatalı parola mesajı) ekranları görüldü; sonraki ekranlar otomatik testle uçtan uca çalıştırıldı.

---

## 2026-12-01 — Faz 19: 19.14 tarayıcı testleri

- **Playwright + axe (CI'da):** `playwright.config.ts`, `tests/e2e/` — misafir havale siparişi (ürün → sepet → ödeme formu → il seçimiyle yüklenen kargo/ödeme → sözleşmeler → sipariş sayfası), ürün galerisi tam ekran/Esc, hatalı müşteri girişi, panel giriş sayfası, gizli yolların 403/404 olması; 8 mağaza sayfasında WCAG 2.1 AA axe taraması (critical/serious = 0). Masaüstü ve mobil projeler.
- **CI işi `e2e`:** MySQL servisi, demo veri, Playwright ve Chromium yalnızca CI'da (`--no-save`); başarısızlıkta rapor artefaktı. Yerelde indirme yapılmadı; seçiciler yerel tarayıcıda aynı akış elle yürütülerek doğrulandı.
- **Akışta bulunan hata (düzeltildi):** oturumda kalmış ama silinmiş müşteri kimliği `auth('customer')->id()` tarafından döndürüldüğü için sepet oluşturma 500 veriyordu (yabancı anahtar). Sepet ve KVKK başvurusunda müşteri artık çözümlenmiş kullanıcıdan alınıyor; regresyon testi eklendi.

---

## 2026-12-01 — Faz 19: 19.13 Larastan seviye 7 ve kapsam kapısı

- **Larastan 6 → 7:** 89 bulgu kök nedeninden düzeltildi (bastırma/baseline yok):
  - Panelde `auth()->user()` müşteri ve personel modellerinin birleşik tipini döndürüyordu (32 yer) → `App\Filament\Support\Admin::user()/id()` (yalnızca `web` guard'ı, tipli `User`).
  - `list` beklenen yerlerde anahtarları korunmuş diziler → `array_values`.
  - `__()` dizi de döndürebildiğinden tipli kodda `__s()` yardımcısı (her zaman metin).
  - Dosya akışlarında (`fopen`) `false` denetimi; bildirimlerde `routeNotificationFor` varlığı denetimi; Fortify ekranları tipli `authPage()`.
  - `Money::percentage()` sayısal olmayan oranı açıkça reddeder; eksik kesir basamağı güvenli okunur.
  - Panel/form verisinden alan eylemlerine şekli belli diziler (yasal metin taslağı, iletişim formu); müşteri kimliği `int` olarak.
- **Kapsam kapısı:** CI'da (PHP 8.6, pcov) `app/Domain` satır kapsamı %80'in altındaysa iş başarısız (`.github/scripts/coverage-gate.php`; eşik `DOMAIN_COVERAGE_MIN` depo değişkeniyle değişir). Yerelde kapsam sürücüsü (pcov/xdebug) olmadığı için ilk ölçüm CI'da yapılacak.
- `composer ci` temiz, 391/391.

---

## 2026-12-01 — Faz 19: 19.12 AVIF görseller

- **Dönüşümler:** görüntü kütüphanesi (GD `imageavif` / Imagick) AVIF destekliyorsa ürün görsellerine `thumb-avif` (400), `square-avif` (800), `large-avif` (1600) türevleri eklenir — WebP'lerle aynı ölçüler, `media` kuyruğunda. `MEDIA_AVIF=auto|true|false` (`config/media-library.php`).
- **Sunum:** ürün kartı (Sade, Zarif) ve ürün sayfası `<picture><source type="image/avif" …><img … webp></picture>`; AVIF kümesi yalnızca tüm genişlikler üretilmişse yazılır, desteklemeyen tarayıcı WebP alır. `Image` DTO: `cardSrcsetAvif`, `mainSrcsetAvif`.
- **Doctor:** "Görsel biçimleri" (AVIF + WebP / AVIF kapalı / sunucuda destek yok).
- **Var olan görseller:** `php artisan media-library:regenerate --only-missing` (kuyrukta; AVIF kodlaması WebP'den yavaştır, gece çalıştırın).
- **Testler:** 3 yeni (AVIF açık/kapalı, doctor); AVIF desteği olmayan ortamda AVIF testi atlanır.

---

## 2026-12-01 — Faz 19: 19.11 sağlayıcı üzerinden para iadesi

- **Kaynaklar doğrulandı:** PayTR iade API'si resmî dokümandan (dev.paytr.com/iade-api): `POST https://www.paytr.com/odeme/iade`, form alanları `merchant_id`, `merchant_oid`, `return_amount` (noktalı ondalık, ör. `11.97`), `paytr_token = base64(HMAC-SHA256(merchant_key, merchant_id+merchant_oid+return_amount+merchant_salt))`, isteğe bağlı `reference_no`; yanıt `status=success` ya da `error`/`failed` + `err_no`/`err_msg`; kısmi iade destekli. iyzico: kurulu resmî SDK'daki tutar bazlı iade (`AmountBaseRefund`, `POST /v2/payment/refund`: `paymentId`, `price`, `ip`).
- **`RefundsPayments` sözleşmesi** (iyzico, PayTR ve yerel sahte sürücü uygular; sürücüler durum değiştirmez) ve **`RefundPaymentAction`**: kilit altında iade edilebilir tutar denetimi (ödenen − iade edilen) ve "işlemde iade var" engeli (çift tıklama/eşzamanlılık) → `pending` kayıt → kilit dışında sağlayıcı çağrısı → sonuç: `succeeded` (ödemenin iade edilen tutarı artar) ya da `failed`; her denemede maskelenmiş işlem kaydı ve etkinlik kaydı. Sağlayıcı yanıt vermezse iade yapılmamış sayılır ve sağlayıcı panelinden kontrol istenir.
- **Panel:** sipariş sayfasında **"Kart iadesi (sağlayıcıdan)"** (tutar + sebep, onaylı; sipariş durumunu değiştirmez) ve iade taleplerinde **"Sağlayıcıdan iade et (kart)"** seçeneği (önce para iadesi, başarılı olursa talep kapanır; reddedilirse talep açık kalır). Yalnızca ödeme yönetme yetkisi olanlar. Havale/kapıda ödemede elle iade akışı (K-046) değişmedi.
- **Yeni model:** `App\Domain\Payment\Models\Refund` (`refunds` tablosu Faz 7'den beri vardı). Sağlayıcıya giden iade referansı `R` + UUID (harf/rakam, 33 karakter).
- **Canlı öncesi (kullanıcı):** sandbox/test anahtarlarıyla bir kısmi ve bir tam iade denemesi; PayTR'de test modunda yanıtta `is_test=1` gelir.
- **Testler:** 6 yeni (kısmi → tam iade ve üst sınır, sağlayıcı reddinde tutarın değişmemesi, bekleyen iade engeli ve kart dışı ödeme, PayTR istek alanları/token formülü/hata ayrıştırma, iyzico paymentId+tutar, sipariş sayfasından panel iadesi). İade talebindeki seçenek aynı eylemi kullanır; ayrı panel testi yazılmadı.

---

## 2026-12-01 — Faz 19: 19.10 müşteri için isteğe bağlı iki adımlı doğrulama

- **Hesabım → Güvenlik** (`/hesabim/guvenlik`, şifre onayı arkasında): aç → QR kod + elle girilecek anahtar → uygulamadaki 6 haneli kodla **onaylanmadan açılmaz** → kurtarma kodları **yalnızca bir kez** gösterilir; yeni kurtarma kodları oluşturma; kapatma; yarım kalan kurulumu iptal.
- **Giriş:** şifreden sonra `/giris/iki-adimli-dogrulama` (doğrulama kodu ya da "telefonuma erişemiyorum" ile kurtarma kodu; kullanılan kod yenisiyle değişir). Deneme sınırı: yarım giriş oturumu + IP başına 5/dk, hesap başına 20/saat.
- **E-posta:** 2FA açılınca ve (açıkken) kapatılınca hesap sahibine kapatılamayan güvenlik bildirimi (`AccountSecurityChanged`); onaylanmamış kurulumun iptali bildirim üretmez.
- **Altyapı:** Fortify `twoFactorAuthentication(confirm, confirmPassword)`, Türkçe yollar, `customers.two_factor_*` kolonları (gizli anahtar ve kodlar şifreli, `Hidden`). Yönetici paneli 2FA'sından bağımsız.
- **Tarayıcıda uçtan uca denendi** (geçici yerel hesapla, sonra silindi): şifre onayı → kurulum → hatalı kod uyarısı → onay → kurtarma kodları → çıkış → girişte kod ekranı → kurtarma koduyla giriş → kapatma; iki e-posta kuyruktan gönderildi.
- **Denemede bulunan hatalar:** (1) `Route::redirect` tüm HTTP metotlarını kaydedip Fortify'ın aynı adresteki POST/DELETE uçlarını eziyordu (2FA açılamıyordu) → yalnızca GET yönlendirme; (2) QR kodu adım metninin üstüne düşüyordu → düzen düzeltildi.
- **Testler:** 4 yeni (şifre onayı ve kodla onay, kurtarma kodlarının bir kez gösterilmesi, girişte kod/kurtarma kodu, kapatma bildirimi ve GET yönlendirmesi, deneme sınırı).

---

## 2026-12-01 — Faz 19: 19.9 ürün görseli yakınlaştırma ve tam ekran galeri

- **Yakınlaştırma:** masaüstünde (fare/ince işaretçi) ana görselin üzerinde imlecin olduğu nokta 2× büyür; dokunmatik cihazlarda kapalı. Hareket azaltma tercihinde geçiş animasyonu yok.
- **Tam ekran görüntüleyici:** ana görsele tıklayınca/Enter ile açılır; büyük görsel (`large`, 1600 px), sayaç ("2 / 3", ekran okuyucuya duyurulur), önceki/sonraki düğmeleri, **← / →** ve **Esc**, mobilde **kaydırma**. Açılınca odak "Kapat"a gider, odak görüntüleyicide kalır, kapanınca o an gösterilen görselin düğmesine döner; sayfa kaydırması kilitlenir.
- **Uygulama:** `resources/js/product-gallery.js` (Alpine bileşeni, ek kütüphane yok; mağaza betiği 16 KB gzip), `themes/sade/views/pages/product.blade.php`. Ana görsel artık erişilebilir bir düğme ("Görseli büyüt: …").
- **Doğrulama:** tarayıcıda masaüstü (yakınlaştırma, klavye, odak) ve 375 px mobil (kaydırma, yakınlaştırma kapalı, yatay taşma yok). Yerel demo ürüne ("Damla Kehribar 33'lük") 3 deneme görseli eklendi.
- **Testler:** 2 yeni (galeri işaretlemesi ve erişilebilirlik öznitelikleri, görselsiz üründe tetikleyici olmaması).

---

## 2026-12-01 — Faz 19: 19.8 düzenlenebilir bildirim metinleri

- **Panel (Ayarlar → Bildirimler → E-posta metinleri):** 8 müşteri e-postası (sipariş alındı, ödeme alındı, kargoya verildi, teslim edildi, iptal, iade güncellemesi, stok geldi, terk edilmiş sepet) için **konu**, **giriş** ve **kapanış** paragrafı. Boş alan = varsayılan metin. Sipariş tablosu, banka bilgileri, sözleşme ekleri ve düğmeler değiştirilemez (işlemsel/yasal içerik).
- **Yer tutucular:** `{magaza}`, `{ad}`, `{siparis_no}`, `{tutar}`, `{kargo_firmasi}`, `{takip_no}`, `{urun}`, `{iade_no}`, `{iade_durumu}` — bildirime göre beyaz liste; bilinmeyen yer tutucu kaydedilemez (alan altında hata). Yalnızca düz metin; konu tek satır.
- **Önizleme** kayıtlı metinlerle (ödeme alındı eklendi) ve **Deneme e-postası** (son sipariş verisiyle yalnızca giriş yapmış yöneticiye).
- **Mimari:** `StoreNotification::toMail()` artık tek giriş noktası (`final`): bildirimler `buildMail()` + `templateVars()` tanımlar, `NotificationTemplates` panel metinlerini uygular. Ayar: `notifications.templates`.
- **Güvenlik düzeltmesi (önceden var olan):** e-posta selamlamasındaki müşteri adı ve yönetici uyarılarındaki ziyaretçi metni (ör. iletişim formu konusu) Markdown olarak işleniyordu; `[metin](https://…)` yazılarak mağazanın kendi e-postasında **tıklanabilir bağlantı** üretilebiliyordu (misafir siparişte başkasının e-postasıyla oltalama). Artık biçim ve bağlantı karakterleri etkisiz.
- **Testler:** 3 yeni (metin uygulama + kaçış, panel doğrulama/kayıt/önizleme/deneme e-postası, yönetici uyarısında bağlantı oluşmaması).

---

## 2026-12-01 — Faz 19: 19.7 blog etiketleri

- **Veri:** `post_tags` (ad, benzersiz slug) + `post_post_tag`. Etiketler serbest metin; aynı slug'a düşen yazımlar ("Kehribar", " kehribar ", "KEHRİBAR") tek etikette birleşir, HTML temizlenir, yazı başına en fazla 10, ad 40 karakter.
- **Panel:** blog yazısı formunda **Etiketler** (var olan etiketlerden öneri). `SaveContentAction::post()` `tags` verilmezse etiketlere dokunmaz, boş liste temizler.
- **Mağaza:** yazı sayfasının altında etiket bağlantıları; `/blog/etiket/{slug}` (yalnızca yayındaki yazılar; yazısı yoksa 404).
- **SEO:** zayıf içerik koruması — `PostTag::MIN_POSTS_FOR_INDEX` (2) altındaki etiket sayfaları `noindex` ve site haritasına girmez.
- **Testler:** 2 yeni (birleştirme/temizleme, etiket sayfası, taslak yazının görünmemesi, noindex ve site haritası eşiği, etiketleri koruma/temizleme, panelden düzenleme).

---

## 2026-12-01 — Faz 19: 19.6 kampanya rozeti ve koşul sayfaları

- **Panel:** kampanyaya **Sitede göster** ve **Sayfa adresi** (boşsa görünen addan; küçük harf/rakam/tire, silinmiş kayıtlarla da çakışmaz). Migration: `promotions.is_public`, `promotions.slug` (benzersiz).
- **Mağaza:** `/kampanyalar` (devam eden, sitede gösterilen kampanyalar) ve `/kampanya/{slug}` (koşullar: açıklama, başlangıç/bitiş, en az tutar/adet, ilk sipariş, indirimli ürün hariç, üst sınır, kategori/marka bağlantıları + kampanyalı ürünler). Kupon kodları gösterilmez. Site haritasına ve alt bilgiye (varsa) eklendi.
- **Rozet:** ürün kartında (Sade + Zarif) ve ürün sayfasında kampanya adı + "Koşullar" bağlantısı + "indirim sepette uygulanır" notu. **Yanıltıcı olmama kuralı (K-089):** rozet yalnızca otomatik kampanyada ve ürünün kendisi/markası/birincil kategorisi kapsamdaysa; "indirimli ürünler hariç" kampanya indirimdeki ürüne rozet koymaz. Üstü çizili fiyat gösterilmez (30 gün en düşük fiyat kuralı).
- **Performans:** rozet kuralları ve alt bilgi bayrağı tek önbellek kaydında (`PublicCampaigns`, istek başına tek örnek); kampanya kaydedilince temizlenir, tarih aralığı istek anında denetlenir. Liste sayfalarının sorgu bütçeleri değişmedi.
- **Testler:** 3 yeni (rozet ve sayfalar, kapsam dışı/gizli/bitmiş kampanya, indirimli ürün hariç kuralı, kupon kodunun sızmaması, geçersiz adres).

---

## 2026-12-01 — Faz 19 (1/3): plan temizliği, ilişkili ürünler, dışa aktarma, zamanlanmış indirim, kademeli indirim

- **19.1 Plan temizliği:** sonraki fazlarda yapıldığı hâlde işaretsiz kalan 11 madde kodla doğrulanıp işaretlendi; kalanlar Faz 19/21 adımlarına bağlandı. Panelde ürün düzenleme ekranındaki "Mağazada gör" düğmesi (Faz 5'ten beri kapalıydı) yayındaki ürünler için açıldı.
- **19.2 İlgili / çapraz / üst satış:** `SyncProductRelationsAction` (sıra korunur; kendisi, olmayan ürün ve tekrar elenir; tür başına 20), `ProductRecommendations` sorgusu. Panelde ürün formuna **İlişkili ürünler** sekmesi (ad/SKU araması). Mağazada ürün sayfasında **"Bir üst model"**, sepette **"Bunlarla birlikte iyi gider"** (sepettekiler hariç, stoktakiler önce); yalnızca yayındaki ürünler.
- **19.3 Ürün dışa aktarma:** `store:export-products` ve panelde **CSV indir**. İçe aktarmayla aynı kolonlar → Excel'de düzenleyip `store:import-products` ile geri yükleme (gidiş-dönüşte hiçbir şey değişmediği testli). Varyantlı ürünlerde varyant başına satır (yalnızca fiyat/stok). **CSV formül enjeksiyonu** koruması: `=`, `+`, `-`, `@` ile başlayan metin hücrelerine `'` eklenir, içe aktarma bunu geri alır.
- **19.4 Zamanlanmış indirimler (`catalog:refresh-scheduled`, 5 dk):** başlangıç/bitiş anı geçen indirimler için fiyat geçmişi kaydı ("son 30 gün en düşük fiyat" bu kayda dayanır), ürünün liste fiyatı ve `ProductPriceChanged`. **Düzeltilen hata:** zamanı gelen indirim, ürün bir daha kaydedilene kadar fiyat sıralaması/filtresinde eski fiyatla görünüyordu.
- **19.5 Kademeli indirim:** yeni kampanya türü `tiered_percentage` (5 kademeye kadar; tutar kampanya kapsamındaki ürünlerin indirim öncesi toplamı), sırasız/azalan kademe reddedilir. Motor saf kalır; `PromotionEngine::nextTier()` sepette **"X ₺ daha ekleyin, %Y indirim kazanın"** ipucunu verir.
- **Testler:** 13 yeni (ilişki senkronu, ürün sayfası/sepet önerileri, panel kaydı; dışa aktarma gidiş-dönüş + formül koruması + panel indirme; zamanlanmış indirim başlangıç/bitiş/tekrar işlememe; kademe motoru, eksik tutar ipucu, doğrulama, panel kaydı, sepet ipucu).

---

## 2026-12-01 — Faz 19–22 planlandı

- Yeni planlar: [Faz 19 kalan kod işleri](plans/faz-19-kalan-kod-isleri.md), [Faz 20 gelişmiş kurulum](plans/faz-20-web-kurulum.md) (web sihirbazı, `install.json`, kurulum API'si, `AGENTS.md`), [Faz 21 WordPress tarzı tema sistemi](plans/faz-21-tema-sistemi-v2.md) (kancalar, `theme.php`, şablon hiyerarşisi, bölgeler/bloklar, menü konumları, canlı önizleme, zip tema), [Faz 22 eklenti sistemi](plans/faz-22-eklenti-sistemi.md).
- Kullanıcı kararları: K-085 (sınırlı tema PHP'si), K-086 (zip tema yükleme varsayılan kapalı), K-087 (kurulum belirteci), K-088 (eklentiler ayrı faz). CLAUDE.md tema kuralı K-085'e göre güncellendi.

---

## 2026-12-01 — Faz 18: Yayına alma hazırlığı (kod tarafı)

- **Kategori ağacı:** `sites/tesbih/catalog/categories.php` (Tesbihler › Kehribar (damla/sıkma/fosil), Oltu, Kuka, Sedef, Gümüş, Ağaç, Doğal taş, 99'luk; Aksesuarlar › Püskül/İmame/Kutu; Hediyelik) ve genel `php artisan store:import-categories` (`ImportCategoryTreeAction`): kimlik slug, var olan kategoriye dokunmaz, tekrar çalıştırılabilir.
- **Toplu ürün içe aktarma — `php artisan store:import-products`** (`ImportProductsAction`): UTF-8 CSV (`;`/`,` otomatik, BOM), `--template`, `--dry-run` (tüm satırlar gerçek kurallardan geçip geri alınır), `--images` (kolon ya da `SKU.jpg`/`SKU-2.jpg` eşleşmesi; klasör dışına çıkan yollar ve desteklenmeyen türler reddedilir; URL'den indirme yok — K-024), `--publish`. SKU ile ekle/güncelle; boş hücre mevcut değeri korur (`SaveProductAction`'ın boşa düşüreceği alanlar önceden doldurulur), `sale_price=-` indirimi kaldırır, stok farkı "İçe aktarma" hareketi; varyantlı ürünün SKU'sunda yalnızca fiyat/stok. Bilinmeyen kolon/kategori/özellik değeri ve dosyada tekrarlanan SKU hata; her satır kendi işleminde, hatalı satır diğerlerini durdurmaz. 5.000 satır sınırı.
- **Geri yükleme tatbikatı — `php artisan store:restore-drill`** (`App\Support\Backup\RestoreDrill`): en yeni yedeği (uzak disk dâhil) indirir, parolayla açar (`CHECKCONS`, güvensiz arşiv yolu reddi), dökümde kritik tabloları doğrular; `--import` ile **ayrı ve boş** `restore_drill` veritabanına (`DRILL_DB_*`; uygulama veritabanıyla aynıysa veya boş değilse reddedilir) `mysql` istemcisiyle yükler (parola `MYSQL_PWD` ile, komut satırında değil), satır sayılarını canlıyla yan yana gösterir, tabloları siler. Çözülmüş dosyalar her durumda silinir. Her ayın 1'inde zamanlanmış; `store:doctor`'a "Geri yükleme tatbikatı" denetimi (35 gün).
- **`deploy/smoke.sh`:** kritik sayfalar 200, gizli yollar (`.env`, `.git`, `storage/logs`, `vendor`, `horizon`…) 403/404, HTTP→HTTPS, güvenlik başlıkları (HSTS yalnızca https'te), `X-Powered-By` sızıntısı, robots site haritası. `deploy.yml`'a "Duman testi" adımı (başarısızsa otomatik geri alma).
- **`deploy/env.production.example`:** canlı `.env` şablonu (açıklamalı; gizli değerler `<...>`).
- **Dokümantasyon:** yeni [LAUNCH.md](LAUNCH.md) (kararlar, kurulum sırası, CSV kolon başvurusu, panel/dış kayıt listeleri, yayın günü, geri dönüş) ve [RUNBOOK-RESTORE.md](RUNBOOK-RESTORE.md); PLAN, DEPLOY, SECURITY, TESTING, README güncellendi.
- **Testler:** 10 yeni (kategori ağacı idempotent; CSV deneme kipi hiçbir şey yazmaz; ekle + görsel eşleme + güncelleme/stok hareketi/indirim kaldırma; bilinmeyen kolon, tekrar SKU, klasör dışı görsel; şablon; tatbikat şifreli arşiv, yanlış parola, eksik tablo/yedek yok, uygulama veritabanına yükleme reddi, doctor uyarısı).

---

## 2026-12-01 — Faz 17: Çoklu site kurulumu ve dağıtım

- **`php artisan store:install`:** Laravel Prompts sihirbazı (etkileşimli) veya seçeneklerle (etkileşimsiz). Site kodu/ad/adres/tema/para birimi/diller/sipariş öneki/panel yolu (rastgele öneri)/yönetici/demo veri; özet tablosu; adımlar: `.env` (yalnızca siteye özel, gizli olmayan değerler + boşsa `APP_KEY`), migration, temel veriler (roller, iller, kargo, yasal metin iskeletleri), ayarlar, `sites/{kod}/` iskeleti, `storage:link`, sürüm kaydı. Adımlar tekrar çalıştırılabilir; kurulu sitede `--force` gerekir (canlıda yasak). Şifreler seçenek olarak alınmaz: etkileşimsiz kurulumda Filament'in şifre sıfırlama altyapısıyla tek kullanımlık "şifre belirle" bağlantısı.
- **`EnvWriter`:** satırı yerinde günceller/ekler, yorumları korur, gerekirse tırnaklar ve kaçışlar, satır sonu ve geçersiz anahtarı reddeder, dosyayı atomik yazar ve `0600` yapar.
- **`php artisan store:doctor`:** 30 denetim (ortam, altyapı, kurulum, güvenlik, mağaza) — SECURITY/PERFORMANCE kontrol listelerinin otomatik hâli; canlıda yayın engelleri **hata** ve komut başarısız. Zamanlayıcının çalıştığını her dakika yazılan nabızdan, Horizon'u gözetmen kaydından okur. `--json`.
- **`php artisan store:update`:** dağıtım kancası — migration, `optimize`, Horizon işçilerini yenileme, sürüm kaydı (bakım moduna almaz).
- **Site izolasyonu:** önbellek, Redis, oturum çerezi ve Horizon önekleri artık `APP_NAME` yerine `STORE_CODE`'dan; aynı sunucu/Redis'i paylaşan siteler karışmaz.
- **Dağıtım kiti (`deploy/`):** `deploy.sh` (git aynası → sürüm klasörü → paylaşılan `.env`/`storage` → bağımlılıklar + derleme → `store:update` → atomik `current` değişimi → FPM yeniden yükleme → eski sürüm temizliği; `rollback`), nginx, Horizon supervisor, cron ve php.ini (OPcache) şablonları, `sites.example.json`.
- **GitHub Actions `deploy.yml`:** elle tetiklenir (dal/etiket + halka); siteler sırayla, her biri GitHub Environment (gizli değerler orada, isteğe bağlı onay); `/up` sağlık kontrolü + `store:doctor`; başarısızlıkta o site otomatik geri alınır, kalanlar dağıtılmaz.
- **Kurulum kaydı:** yeni `install` ayar grubu (`installed_at`, `core_version`); `config('store.core_version')` = `1.0.0-beta.1`. Yerel geliştirme kurulumu `store:update` ile kayda alındı.
- **Dokümantasyon:** yeni **`docs/DEPLOY.md`** (kurulum, sunucu bileşenleri, sıfır kesinti, genişlet → daralt migration kuralı, halka bazlı çekirdek güncellemesi, barındırma seçenekleri, tenancy geçiş yolu); `sites/README.md` güncellendi.
- **Testler:** 9 yeni (EnvWriter güvenliği, etkileşimsiz kurulum uçtan uca + tekrar/--force, girdi doğrulaması ×4, doctor geliştirme/canlı, update sürüm kaydı, site önekleri). Toplam 346/346; `composer ci` temiz.

---

## 2026-11-30 — Faz 16: Test, kalite ve CI

- **Larastan seviye 5 → 6** (29 bulgu düzeltildi: dizi değer tipleri, Eloquent kapsam (scope) jenerikleri). spatie/laravel-settings karmaşık `@var` belgelerini çözümleyemediği için ayar sınıflarında `@phpstan-var` kullanıldı.
- **Mimari testleri:** alan katmanı HTTP/panel/Livewire katmanlarına bağımlı değil; mağaza, hesap ve ödeme denetleyicileri `DB` kullanmaz; alan Action'ları `final`; değer nesneleri `final readonly`; `env()` uygulama kodunda yok (+ Faz 14 güvenlik kuralları).
- **Bulunan kural ihlali düzeltildi:** iade edilebilir adet hesabı `Store\OrderController` içinde ham sorguyla yapılıyordu → `ReturnActions::returnable()` (aynı sorgu `request()` içindeki kopyayla birleşti).
- **Testlerde dış istek engeli:** `Tests\TestCase` her testte `Http::preventStrayRequests()`; hiçbir test gerçek servise gitmiyormuş (tüm paket yeşil).
- **Yeni testler:** kargo hesaplayıcıları (eşik sınırı, ağırlık kademeleri ve başlayan her ek kg, il → bölge → varsayılan, izinli iller, alt/üst sipariş tutarı, pasif yöntem) + 5 mimari kural. Toplam 337/337.
- **Rector:** tüm depo Rector-temiz (10 dosyada küçük modernleştirme); CI'da `--dry-run` kapısı.
- **CI (GitHub Actions):** `ci.yml` — Biçim ve Rector, Larastan, Testler (PHP 8.5/8.6 matrisi, MySQL 8.4 servisi, 4 süreç paralel, 8.6'da pcov kapsam raporu iş özetine + artefakt), Ön yüz derlemesi, Bağımlılık güvenliği (`composer audit`, `npm audit`), Gizli anahtar taraması (gitleaks). `nightly.yml` — yeni güvenlik uyarıları + Lighthouse (mobil, `lighthouserc.json` bütçesi). `dependabot.yml` — composer/npm/actions.
- **Komutlar:** `composer ci` (CI'ın yerel karşılığı), `composer test:parallel`. `composer audit` terk edilmiş paketleri raporlar ama başarısız saymaz (açık yok).
- **Dokümantasyon:** yeni **`docs/TESTING.md`** (komutlar, test düzeni ve kuralları, CI işleri, dal koruması, kapsam).
- **Ertelenenler:** tarayıcı testleri (Playwright indirmesi izin gerektiriyor), mutasyon testi, Larastan 7, kapsam kapısı (ilk CI ölçümünden sonra).

---

## 2026-11-30 — Faz 15: Performans

- **Ölçüm:** sayfa başına sorgu sayısı ve süreleri ölçüldü (ana sayfa 17 sorgu / ~31 ms, ürün 24 / ~33 ms, sepet 7 / ~10 ms; tüm sorgular indeksli). Sonuçlar ve canlı kontrol listesi: yeni **`docs/PERFORMANCE.md`**.
- **Sorgu bütçesi testleri:** `countQueries()` yardımcısı; ana sayfa, kategori ve arama sayfalarının sorgu sayısı katalog büyüdükçe artmıyor (3 → 15 ürün), ürün sayfası ≤ 30 sorgu.
- **JavaScript:** mağazada Livewire bileşeni olmadığı için `@livewireScripts/@livewireStyles` kaldırıldı; Alpine Vite ile ayrı paket (`resources/js/storefront.js`, 43 KB / gzip 15,6 KB). Kategori sayfasında aktarılan toplam 827 KB → 262 KB, yerel LCP 340 → 164 ms. Panel kendi paketini kullanmaya devam ediyor.
- **Görseller:** yeni `square` (800 kare WebP) dönüşümü; ürün kartı ve ürün galerisinde `srcset`/`sizes`, `width`/`height` (CLS 0), LCP görseline `fetchpriority="high"`, diğerleri tembel yükleme. Dönüşümler `media` kuyruğunda; Horizon'a ayrı `supervisor-media` gözetmeni (bildirim e-postalarını geciktirmez).
- **Önbellek:** spatie settings istek içi memo varsayılan açık (`SETTINGS_CACHE_MEMO`).
- **Medya CDN:** `MEDIA_DISK=s3` + `AWS_URL` ile S3 uyumlu disk/R2; CSP `img-src` medya kökenini otomatik ekliyor.
- **Üretim önbellekleri:** `php artisan optimize` ile tüm sayfalar çalışıyor (config/route/view/event önbellekleri doğrulandı).
- **Ertelenenler (gerekçeli):** misafir tam sayfa önbelleği, Octane, AVIF (PERFORMANCE.md). Lighthouse bu ortamda izin kısıtı nedeniyle çalıştırılamadı; Web Vitals tarayıcının Performance API'siyle ölçüldü.
- **Tarayıcıda doğrulandı:** Alpine paketiyle çerez paneli, ödeme adımında ile göre kargo yeniden hesabı çalışıyor; konsol hatası yok.
- **Testler:** 7 yeni (sorgu bütçesi ×5, CDN kökeni CSP'de, mağazada Livewire paketi yok). Toplam 328/328; Pint ✓, Larastan 0.

---

## 2026-11-30 — Faz 14: Güvenlik sertleştirme

- **Başlıklar (`SecurityHeaders`, en dış ara katman):** `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, `Cross-Origin-Opener-Policy: same-origin`, `X-Powered-By` kaldırıldı; HSTS yalnızca canlıda ve HTTPS'te (`config/security.php`).
- **CSP (`ContentSecurityPolicy`):** mağazada `default-src 'self'`, betik/stil için istek başına **nonce** (Vite, Livewire ve tema stilleri otomatik), `object-src 'none'`, `frame-ancestors 'self'`, `form-action 'self'`; Alpine için `'unsafe-eval'`; ölçüm/reklam alan adları **yalnızca çerez onayı verilince**, Turnstile ve PayTR yalnızca gerekirse; canlıda `upgrade-insecure-requests`. Panelde (Filament satır içi betik kullanır) yalnızca çerçeveleme/eklenti/form sınırları. `CSP_REPORT_ONLY` ile rapor modu, `CSP_REPORT` ile `/csp-report` (kişisel veri kırpılarak log). Satır içi `onchange`/`onclick` kaldırıldı; tüm `<script>`/`<style>` etiketleri nonce'lu.
- **Turnstile:** sunucu doğrulaması resmi dokümana göre (`siteverify`, `cf-turnstile-response`, 2048 karakter sınırı, kapalı-güvenli); `VerifyTurnstile` ara katmanı + tema bileşeni: kayıt, şifre sıfırlama, iletişim, bülten, stok alarmı, KVKK başvurusu, sipariş takibi. Anahtar girilmeden kapalı.
- **Güvenlik incelemesi bulguları ve düzeltmeler:**
  - Fortify'ın kayıt gönderim rotasının adı `register.store` olduğu için **kayıt hız sınırı hiç uygulanmıyordu ve "kayıt kapalı" ayarı yalnızca formu gizliyordu** (POST ile hesap açılabiliyordu) — düzeltildi, testlendi.
  - `.gitignore` `storage/app` içeriğini dışlamıyordu: commit anında yüklenen dosyalar, özel dosyalar ve yedekler depoya girebilirdi — Laravel'in klasör başına `.gitignore` dosyaları geri getirildi.
  - Marka logosu ve kategori görsel koleksiyonları dosya türü kısıtlamıyordu — yalnızca JPEG/PNG/WebP (SVG kapalı) model düzeyinde de zorunlu.
  - Güvenilir vekil ayarı `env()` ile önyüklemede okunacaktı (config önbelleğinde boş kalır) — `config/security.php`'ye taşındı.
  - Oturum: şifreleme varsayılan açık, `secure` canlıda varsayılan açık.
  - İncelenip sorun bulunmayanlar: tüm `{!! !!}` kullanımları (temizlenmiş zengin metin veya `JSON_HEX_TAG`'li JSON-LD), ham SQL (sabit veya bağlamalı), panel yetki kapsamı (her kaynak `canViewAny` veya Policy), korumasız toplu atama yok, uygulamada hata ayıklama/tehlikeli fonksiyon yok.
- **Yedekleme:** `spatie/laravel-backup` 10.5 — veritabanı + `storage/app/public` + `sites/` (kod ve `.env` hariç), `BACKUP_ARCHIVE_PASSWORD` ile AES şifreli zip, `backups` diski (web dışı) + `BACKUP_DISKS` ile uzak hedef; her gün temizlik 01:00, yedek 01:30, izleme 03:30. Yerelde denendi (çalıştı, deneme arşivi silindi).
- **Bağımlılıklar:** `composer audit` ve `npm audit` — bilinen açık yok (yalnızca bazı dolaylı paketler "terk edilmiş" listesinde).
- **Testler:** 11 yeni (başlıklar + nonce'un sayfadaki tüm betik/stillerle eşleşmesi + satır içi olay yok, onaya bağlı CSP alan adları ve panel CSP'si, rapor modu ve rapor uç noktası, Turnstile iletişim ve kayıt, SVG yükleme reddi, oturum varsayılanları) + 4 mimari kural (hata ayıklama/tehlikeli fonksiyon yok, kampanya motoru saf, alan katmanı istek okumaz — bilinçli istisnalarla) + kayıt düzeltmesinin regresyon testleri. Toplam 321/321; Pint ✓, Larastan 0.
- **Tarayıcıda doğrulandı:** CSP zorunlu modda ana sayfa, ürün ve ödeme sayfalarında konsol hatası/CSP ihlali yok; Alpine ile hesaplanan ödeme özeti çalışıyor.

---

## 2026-11-30 — Faz 13: Yasal uyum (KVKK, mesafeli satış, çerezler)

> Bu fazda yazılan, mevzuata uyum için **teknik altyapıdır**; metin içerikleri ve süreler hukukçu tarafından belirlenmelidir.

- **Yasal metinler (`app/Domain/Legal`):** `LegalDocumentType` (ön bilgilendirme, mesafeli satış, KVKK aydınlatma, çerez politikası, iptal/iade, kullanım koşulları, ticari ileti onay metni). Taslak → yayın; yayınlanan sürüm model düzeyinde değiştirilemez/silinemez, SHA-256 içerik özeti ve yayınlayan kaydedilir; düzenleme = yeni sürüm. Mağazada `/yasal/{adres}` (sürüm ve yürürlük tarihiyle), alt bilgide bağlantılar. `LegalDocumentSeeder` yalnızca **taslak iskelet** koyar ("hukukçu tarafından hazırlanmalıdır"); hazır hukuki metin üretilmez.
- **Rıza kayıtları:** `consent_records` yalnızca ekleme (güncelleme/silme engelli); amaç, işlem (okundu/verildi/geri çekildi), gösterilen metin sürümü, kaynak, IP özeti; ticari iletiler İYS için "bildirilecek". Kayıt, profil izin değişikliği, bülten onayı/ayrılma, iletişim formu ve çerez bandı yazar. Panelde **Rıza kayıtları** + "İzinli e-postaları dışa aktar (İYS)".
- **Çerez bandı:** zorunlu / analitik / pazarlama; "Tümünü reddet" ve "Tümünü kabul et" eşit; "Tercihleri yönet"; her kategori ayrı rıza kaydı; reddedilen kategorilerin birinci taraf çerezleri silinmeye çalışılır; çerez politikasının yeni sürümü yayınlanınca onay yeniden istenir; alt bilgide "Çerez ayarları". Ölçüm etiketleri (Faz 11) bu kararı okur.
- **Mesafeli satış:** sipariş anında kaydedilen değişmez sözleşme metinleri "Sipariş alındı" e-postasına HTML ek olarak (kalıcı veri saklayıcısı).
- **Fiyat etiketi:** indirimli üründe "Son 30 günün en düşük fiyatı" — indirim başlangıcından önceki 30 günün fiyat geçmişinden (Ayarlar → Ticari'deki anahtarla).
- **KVKK başvurusu:** `/kvkk-basvuru` formu (tuzak alanı, hız sınırı), başvuru numarası, yasal yanıt süresi (`due_at`, varsayılan 30 gün), yöneticiye panel + e-posta uyarısı; panelde **KVKK başvuruları** (süresi geçen kırmızı, durum + yanıt özeti, denetim kaydı).
- **Satıcı bilgileri:** Ayarlar → **Yasal**: unvan, MERSİS, vergi, ticaret sicil, ETBİS, KEP, KVKK e-postası, adres; alt bilgide gösterim; saklama süreleri.
- **Periyodik imha:** haftalık görev — süresi dolan iletişim mesajları, terk edilmiş sepetler, siparişe dönüşmemiş ödeme oturumları silinir; siparişler, sözleşme kopyaları ve rıza kayıtları korunur; her çalıştırma denetim kaydına.
- **Tarayıcıda doğrulandı:** çerez bandı, tercih paneli, reddetme sonrası bandın kapanması.
- **Testler:** 8 yeni test (değişmez sürümlü metinler + XSS temizliği, çerez bandı kararları ve rıza kayıtları + politika güncellenince yeniden onay, rıza izi ve metin sürümü, KVKK başvurusu ve süre, son 30 gün en düşük fiyat, sözleşme ekleri, periyodik imha, satıcı bilgisi ve panel yetkileri). Toplam 309/309; Pint ✓, Larastan 0, Rector uygulandı.
- **Kalan:** hukukçu onaylı metinlerin girilip yayınlanması, İYS API entegrasyonu, sözleşmelerin PDF hâli, işleme envanteri/VERBİS (yazılım dışı).

---

## 2026-11-30 — Faz 12: Bildirimler

- **Altyapı (`app/Domain/Notification`):** `StoreNotification` tabanı — kuyrukta, `afterCommit`, 5 deneme (1 dk → 1 saat); kapatılabilir/zorunlu ayrımı; SMS yalnızca seçili bildirimlerde. `Notifier`: sipariş bildirimleri siparişteki e-posta/telefona (misafir ve üye aynı yol), yönetici uyarıları panel ziline (yetkili kullanıcılar) ve isteğe bağlı e-postaya. `NotificationServiceProvider` olay → bildirim eşlemesini yapar; iş akışı kodu bildirimleri bilmez.
- **E-posta teması:** `resources/views/mail/store.blade.php` (Laravel teması + aktif temanın ana rengi), üstte logo/mağaza adı, altta adres ve iletişim, panelden ek alt bilgi (MERSİS, KEP…). Sipariş özeti kaçışlı HTML tablo.
- **Müşteri e-postaları:** sipariş alındı (havalede banka hesapları, son ödeme zamanı; kapıda ödeme notu), ödeme alındı, kargoya verildi (+ SMS), teslim edildi (cayma süresi sonu), iptal (ödendiyse iade bilgisi), iade talebi (alındı, onay + iade kodu, iade tutarı). Bağlantılar 30 gün geçerli imzalı sipariş adresi.
- **Düzeltme:** ödeme başarıyla sonuçlandığında (`MarkPaymentSucceededAction`) ve ödeme süresi dolduğunda sipariş durumu değişiyor ama `OrderStatusChanged` yayılmıyordu; artık yayılıyor. Ödeme incelemeye düşünce `PaymentNeedsReview` olayı.
- **SMS:** `SmsProvider` arayüzü, `SmsChannel`, Netgsm REST v2 sürücüsü (POST `/sms/rest/v2/send`, HTTP Basic, `msgheader`/`messages`/`encoding: TR`/`iysfilter`; yanıt `code: 00` + `jobid`; hata kodları Türkçe) — resmi dokümandan okunarak; deneme (log) sürücüsü numarayı maskeler. Panelde "Deneme SMS".
- **Stok alarmı:** ürün sayfasında tükenen varyant için "Stoğa girince haber verelim"; üye (doğrulanmış e-posta) doğrudan, misafir onay bağlantısıyla; stok gelince onaylı taleplere bir kez e-posta (yarışta çift gönderim yok).
- **Terk edilmiş sepet:** 15 dakikada bir; hareketsizlikten X saat sonra (ayar), yalnızca ticari ileti izni olan üyelere ve bültene onaylı abone misafirlere, sepet başına bir kez; imzalı bağlantı sepeti tarayıcıya geri yükler.
- **Gönderim kaydı:** `notification_logs` — kod, kanal, maskeli alıcı (`m***@e***.com`, `*** *** ** 67`), durum, sağlayıcı kimliği, hata; 1 yıl sonra silinir. Panel → Sistem → Bildirim kayıtları.
- **Panel:** Ayarlar → Bildirimler (kapatılabilir müşteri e-postaları, e-posta alt bilgisi, önizleme bağlantıları, yeni sipariş e-postası, SMS sağlayıcı/başlık/şifreli kimlik bilgileri, terk edilmiş sepet); `/yonetim/eposta-onizleme/{kod}` son siparişle önizleme.
- **Tarayıcıda doğrulandı:** "Sipariş alındı" e-postası önizlemesi (logo/ad, tablo, düğme, imzalı bağlantı).
- **Testler:** 11 yeni test (havale teyidi + IBAN + ekip uyarısı, kartta yalnızca ödemeden sonra ve ödenmemişe iptal yok, ödeme/kargo/iptal akışı, kapatılan bildirim ve zorunlu teyit, SMS + maskeli kayıt, Netgsm isteği ve hata kodları, iade e-postaları, stok alarmı onayı ve tek gönderim, terk edilmiş sepet izni + geri yükleme, markalı e-posta + önizleme yetkisi, düşük stok panel uyarısı). Toplam 301/301; Pint ✓, Larastan 0, Rector uygulandı.
- **Kalan:** gerçek SMTP/transaksiyonel e-posta servisi ve Netgsm hesabıyla deneme, İleti Merkezi sürücüsü, panelden metin düzenleme, bounce/şikâyet işleme, müşteri bildirim tercihleri.

---

## 2026-11-30 — Faz 11: İçerik, SEO ve pazarlama

- **İçerik (`app/Domain/Content`):** sayfalar (`/sayfa/{slug}`, iletişim şablonu), blog (`/blog`, `/blog/kategori/{slug}`, `/blog/{slug}`; taslak / zamanlanmış, kapak görseli, okuma süresi), menüler (üst menü tanımlıysa kategori ağacının yerine geçer; alt bilgi menüsü sütunlu). Gövde HTML'i kaydederken temizlenir; menü bağlantıları yalnızca site içi yol veya https.
- **Yönlendirmeler:** panelden 301/302/410; ürün, kategori, marka, sayfa ve yazı adresi değişince otomatik 301 (zincir ve döngü oluşmaz). Yalnızca 404 durumunda devreye giren genel ara katman (`HandleRedirects`), sorgu dizesini korur, kullanım sayacı tutar.
- **SEO:** dinamik `robots.txt` (dizinleme kapalıyken `Disallow: /`; açıkken sepet/ödeme/hesap/panel engelli + Sitemap satırı), `sitemap.xml` (akış halinde; kategori, marka, ürün, sayfa, yazı). Yapılandırılmış veri: ana sayfada Organization + WebSite/SearchAction, sayfalarda BreadcrumbList, yazılarda BlogPosting.
- **Ürün beslemesi:** `/besleme/google/{gizli}.xml` — Google Merchant RSS 2.0 (Meta katalog da kabul eder): varyant başına id, başlık, bağlantı, görsel, stok durumu, fiyat ve indirimli fiyat (KDV dahil), marka, GTIN yoksa `identifier_exists=no`. Panelden açılıp kapanır.
- **Ölçüm etiketleri:** GA4 / GTM / Meta Pixel kimlikleri panelden; yalnızca `cookie_consent` çerezinde onay varsa ve kimlik biçimi doğruysa yüklenir (Consent Mode v2 varsayılanları). Onay bandı Faz 13'te.
- **Bülten:** alt bilgide form, çift onay (imzalı bağlantı), herkese aynı yanıt, ayrılma bağlantısı, panelde liste ve onaylıları CSV dışa aktarma.
- **İletişim:** `/iletisim` formu (tuzak alanı, IP başına 3/dk ve 10/saat), mesajlar düz metin olarak saklanır; panelde **İletişim mesajları** (yeni sayısı rozeti, okundu/yanıtlandı/spam).
- **Panel:** İçerik → Sayfalar, Blog, Menüler, Yönlendirmeler; Pazarlama → Bülten aboneleri; Ayarlar → Pazarlama.
- **Tarayıcıda doğrulandı:** örnek sayfa/yazı/alt menü ile blog yazısı, sayfa yolu, alt bilgi sütunları ve bülten kutusu.
- **Testler:** 11 yeni test (sayfa yayını + HTML temizleme + otomatik 301 + döngü yok, ürün adresi değişince 301, elle 301/410 ve güvensiz hedef, blog yayın durumu ve BlogPosting, menü güvenliği ve önbellek yenileme, robots/sitemap dizinleme ayarı, besleme gizli adres ve fiyatlar, onaya bağlı etiketler ve kimlik doğrulaması, bülten çift onay ve tuzak, iletişim formu ve hız sınırı, panel yetkileri ve sayfa oluşturma). Toplam 290/290; Pint ✓, Larastan 0, Rector uygulandı.
- **Kalan:** banner/slider yöneticisi, blog etiketleri, hreflang (ikinci dil), iletişim mesajı için ekibe e-posta bildirimi (Faz 12), Turnstile (Faz 14).

---

## 2026-11-30 — Faz 10: Kampanya ve kuponlar

- **Motor (`app/Domain/Promotion/Engine`):** saf ve deterministik `PromotionEngine` — veritabanı/zaman kullanmaz, yalnızca tamsayı kuruş. Türler: yüzde, sabit tutar, X al Y öde (en ucuzlar bedava), N. ürüne %Z (en ucuzlara), ücretsiz kargo. Kapsam: kategori/marka/ürün, indirimli ürünleri hariç tutma; koşullar: en az sepet tutarı, en az adet, ilk sipariş; en fazla indirim sınırı. Sabit/yüzde indirim satırlara en büyük kalan yöntemiyle kuruş kaybı olmadan dağıtılır.
- **Birleşme:** birleşebilir kurallar öncelik sırasıyla kalan tutar üzerinden art arda; "tek başına" kurallar ayrı hesaplanır, müşteri lehine en yüksek seçenek uygulanır; uygulanmayan kupon için neden döner.
- **Sepet/ödeme:** `CartPricer` motoru çağırır (sepet, ödeme özeti ve sipariş aynı sonucu alır); KDV indirim düşülmüş tutardan; sepette kupon formu, indirim satırları ve kuponun neden uygulanmadığı ("₺600,00 ve üzeri…"); ödeme özetinde indirimler.
- **Sipariş:** sipariş transaction'ı içinde kampanya/kupon satırları kilitlenir, limitler (toplam, kod, müşteri başı — misafirde e-posta özeti, ilk sipariş — e-postayla) kontrol edilir, sayaç artar; `promotion_redemptions` ve `order_adjustments` yazılır; satırlara `discount_amount`. İptal ve ödeme zaman aşımında kullanım geri verilir.
- **Güvenlik:** kupon denemesi 10/dk (oturum), 30/saat (IP), 20/saat (müşteri); var olmayan / pasif / başkasına özel kod aynı mesajı alır; indirim her zaman sunucuda yeniden hesaplanır.
- **Panel:** **Pazarlama → Kampanya ve kuponlar** (tipe göre dinamik form, kapsam ve koşullar, birleşme ve limitler), kupon kodları (tek kod, toplu üretim, pasifleştirme), sipariş ayrıntısında indirim; sipariş sayfası ve yazdırma çıktısında indirim satırları.
- **Tarayıcıda doğrulandı:** 2 × 1.450 ₺ sepette `HOSGELDIN10` (%10) + otomatik "2. üründe %50" birlikte: 2.900 → −290 → −652,50 → 1.957,50 ₺.
- **Testler:** 36 motor birim testi (25 rastgele sepette değişmezler: indirim ≥ 0, ≤ ara toplam, satır payı ≤ satır, sıra bağımsız) + 9 özellik testi (otomatik kampanya uçtan uca ve sipariş kaydı, tek tip geçersiz kod mesajı, koşul açıklaması ve kaldırma, ücretsiz kargo, tek kullanımlık kupon iki ziyaretçide + iptalde geri verme, müşteri başı ve ilk sipariş limitleri, hız sınırı, ayar doğrulaması + toplu üretim, panel yetkisi ve form). Toplam 279/279; Pint ✓, Larastan 0, Rector uygulandı.
- **Kalan:** kademeli indirim, müşteri grubu fiyatı, ürün sayfası kampanya rozeti/koşul sayfası, hediye çeki, kötüye kullanım bildirimleri.

---

## 2026-11-30 — Faz 9: Müşteri hesabı

- **Kimlik doğrulama:** Laravel Fortify 1.44 yalnızca müşteriler için (`customer` guard, `customers` sağlayıcısı, ayrı `customer_password_reset_tokens`). Yönetim paneli Filament girişiyle `web` guard'da kalır. Türkçe yollar: `/giris`, `/kayit`, `/cikis`, `/sifremi-unuttum`, `/sifre-sifirla/{token}`, `/hesabim/eposta-dogrulama`.
- **Güvenlik:** giriş 5/dk (e-posta+IP) ve 20/saat (e-posta); kayıt 5/saat, şifre sıfırlama 5/15 dk, doğrulama e-postası 3/10 dk (IP); askıya alınmış hesap genel hata alır ve açık oturumu sonraki istekte düşer; şifre değişince diğer cihazlar çıkış yapar; e-posta değişikliği mevcut şifre ister ve yeniden doğrulama gerektirir; gizlilik sayfaları şifre onayı ister (15 dk); şifre onay süresi 900 sn.
- **Hesabım (`/hesabim`):** özet, siparişlerim (doğrulanmış e-posta), adreslerim (ekle/düzenle/sil/varsayılan), favorilerim, bilgilerim (profil + şifre), gizlilik (verilerimi indir JSON, hesabımı sil / iptal).
- **Ödeme adımı:** üye girişinde e-posta ve varsayılan adres otomatik dolar; "Bu adresi adres defterime kaydet"; misafir ödeme kapalıysa girişe yönlendirir; sipariş müşteriye bağlanır.
- **Sepet:** girişte sepet hesaba bağlanır, başka cihazdaki aktif sepet birleşir; çıkışta sepet çerezi bırakılır.
- **Misafir siparişleri:** e-posta doğrulandığında aynı e-postayla verilmiş misafir siparişleri hesaba bağlanır (doğrulamadan önce asla).
- **KVKK:** hesap silme talebi → bekleme süresi (varsayılan 14 gün, ayarlanabilir) → her gece 03:00 anonimleştirme; açık siparişte talep alınmaz; siparişler kopyalanmış fatura bilgileriyle saklanır, müşteri bağı koparılır; silme talepleri denetim için ayrı tabloda.
- **Mağaza:** başlıkta hesap simgesi, ürün sayfasında "Favorilere ekle", giriş sayfasında misafir sipariş takibi bağlantısı.
- **Panel:** **Müşteriler** ekranı (liste, filtreler, ayrıntı, siparişler, adresler), askıya al / etkinleştir, doğrulama e-postası ve şifre sıfırlama bağlantısı gönder. Şifre görülemez/atanamaz. "Müşterileri yönet" yetkisi olmayanlar telefonu maskeli görür; müşteri ayrıntısı Livewire durumuna kişisel veri koymaz.
- **Yerel deneme:** `DemoCustomerSeeder` (yalnızca yerel; giriş bilgileri dosyada).
- **Testler:** 21 yeni test (kayıt, doğrulama kuralları, kayıt kapatma, giriş + oturum yenileme + askı, giriş hız sınırı, guard ayrımı, şifre sıfırlama ve tek kullanımlık token, doğrulama ve misafir siparişi bağlama, adres defteri ve IDOR, başkasının siparişi, sepet/sipariş/adres bağlama, misafir ödeme kapalı, favoriler, profil/e-posta/şifre, gizlilik şifre onayı ve veri indirme, hesap silme ve iptali, panel maskeleme ve askıya alma, oturumdayken askı). Toplam 234/234; Pint ✓, Larastan 0, Rector uygulandı.
- **Kalan:** sosyal giriş (Google/Apple anahtarları), müşteri 2FA, stok alarmı, markalı e-posta şablonları (Faz 12), aydınlatma metni/rıza kayıtları (Faz 13), bot koruması (Faz 14).

---

## 2026-11-30 — Faz 8: Sipariş yönetimi

- **Durum makinesi:** `OrderStatus` yeniden yazıldı (Ödeme bekleniyor, Onaylandı, İncelemede, Hazırlanıyor, Kargoda, Teslim edildi, İptal, İade edildi). Her geçiş hangi aktörün (müşteri, yönetici, sistem, ödeme sağlayıcı) yapabileceğiyle tanımlı; `TransitionOrderStatusAction` satırı kilitler, geçmişe yazar ve işlem bitince `OrderStatusChanged` olayını yayar.
- **İşlemler (`app/Domain/Order/Actions`):** iptal (kargoya verilmemiş adetler stoğa döner, rezervasyon ve bekleyen ödemeler kapanır), kısmi gönderi destekli kargo kaydı, teslim edildi (cayma süresi başlar; kapıda ödemede tahsilat kaydedilir), not ekleme, iade akışı (talep → onay/ret → teslim alma → iade kaydı).
- **Şema:** sipariş notları, kargo gönderileri ve kalemleri, iade talepleri ve kalemleri; siparişe onay/kargo/teslim tarihleri, cayma süresi sonu, iptal sebebi. Yeni `order` ayar grubu.
- **Panel:** sipariş ayrıntısında Hazırlamaya başla, Kargoya ver (firma, takip no, adet), Teslim edildi, İncelemeye al / Onayla, Not ekle, İptal et (sebep), yazdırma; kargo, not ve durum geçmişi bölümleri. Sipariş listesinde sekmeler. Yeni **İade talepleri** ekranı. **Ayarlar → Sipariş ve iade** (müşteri iptali, iade talepleri, cayma süresi, kargo takip bağlantıları).
- **Yazdırma:** sipariş özeti ve paketleme fişi (yalnızca sipariş yetkisi olanlar).
- **Mağaza:** sipariş sayfasında durum çizelgesi, kargo takip bağlantısı, mağazadan notlar, iade talepleri, hazırlanmadan önce iptal düğmesi, teslimden sonra iade formu. Misafirler için **Sipariş takibi** sayfası (numara + e-posta; tek tip hata mesajı, dakikada 5 deneme); alt bilgide bağlantı.
- **Güvenlik:** sipariş görüntüleme sayfası artık sipariş alanlarını Livewire durumuna koymuyor (erişim anahtarının özeti tarayıcıya gitmiyordu ama varsayılan davranış gönderirdi); takip bağlantıları yalnızca `https://` şablondan, takip no URL kodlanarak üretilir.
- **Düzeltmeler:** Filament `modifyQueryUsing` kapanışında parametre adı `$query` olmalı (aksi halde boş sorgu enjekte ediliyor); test belleği 512 MB'a çıkarıldı (`phpunit.xml`).
- **Tarayıcıda doğrulandı:** TSB-2026-000002 → Hazırlanıyor → Yurtiçi Kargo ile kargoya verildi; müşteri sayfasında çizelge ve takip no görünüyor; paketleme fişi yazdırılabiliyor.
- **Testler:** 15 yeni test (geçişler, geçersiz geçişler, kısmi gönderi ve güvenli takip bağlantısı, kapıda ödemede teslimle tahsilat, müşteri iptali ve stok iadesi, kargodaki adetlerin stoğa dönmemesi, iade akışı uçtan uca, cayma süresi, notların görünürlüğü, misafir takip ve hız sınırı, panel yetkileri, panel işlemleri). Toplam 213/213; Pint ✓, Larastan 0 hata, Rector uygulandı.
- **Kalan:** müşteri bildirimleri (Faz 12), kargo firması API'leri, e-Arşiv, sağlayıcı üzerinden otomatik para iadesi.

---

## 2026-11-30 — Faz 7 (devam): iyzico ve PayTR sürücüleri

- **Doğrulama:** iyzico Ödeme Formu dokümanı + resmi SDK kaynağı (getter adları), PayTR iFrame API 1. ve 2. adım dokümanları okundu; formüller dokümandan alındı.
- **iyzico (`Drivers/Iyzico`):** `IyzicoClient` arayüzü + `SdkIyzicoClient` (iyzico/iyzipay-php 2.0.64; sandbox/canlı adresler), `IyzicoGateway`: ödeme formu başlatma (alıcı, adresler, sepet kalemleri toplamı = sipariş toplamı; kargo/ek ücretler sanal kalem), başlatma ve sonuç imzası (HMAC-SHA256 hex, ":" ayraç, fiyat normalleştirme), token ile sunucudan sonuç sorgulama, fraud incelemesi → "inceleme gerekli".
- **PayTR (`Drivers/PayTR`):** `PayTRGateway`: get-token isteği (dokümandaki paytr_token formülü, tutar ×100, alfasayısal merchant_oid, base64 sepet), kendi sayfamızda iFrame + iframeResizer, bildirim hash doğrulaması, düz "OK" yanıtı, taksit vade farkı (`total_amount` ≥ `payment_amount`), başarı/başarısız dönüşünde "doğrulanıyor" sayfası.
- **Panel:** Ödeme ayarlarına iyzico (sandbox, API/gizli anahtar, kimlik no yedeği) ve PayTR (test modu, mağaza no, parola, gizli anahtar, bildirim URL'si) bölümleri; en fazla taksit; sağlayıcı listesinde "anahtarlar girilmedi" uyarısı.
- **Güvenlik:** anahtarlar şifreli ayar, formda geri gösterilmez; anahtarlar asla PayTR'ye form alanı olarak gönderilmez (testli); kartla ödeme yalnızca seçili sağlayıcı yapılandırılmışsa görünür.
- **Testler:** 14 yeni test — sahte iyzico istemcisi (imzalı yanıtlar) ve PayTR HTTP taklidi; token formülü testte bağımsız yeniden hesaplanır. Toplam 198/198; Pint ✓, Larastan 0 hata.
- **Kalan:** sandbox/test anahtarlarıyla gerçek deneme, iade API'leri, mutabakat işleri.

---

## 2026-11-30 — Faz 7: Ödeme çekirdeği, havale ve kapıda ödeme

- **Şema:** ödeme denemeleri, sağlayıcı etkileşim kaydı, bildirim kutusu (idempotency), iadeler, banka hesapları, havale bildirimleri; `payment` ayar grubu.
- **Ödeme alanı (`app/Domain/Payment`):** `PaymentGateway` arayüzü, `PaymentManager` (sürücü kaydı, yöntem uygunluğu, kapıda ödeme ücreti), sürücüler: Havale/EFT, Kapıda ödeme, **test kart sağlayıcısı** (yalnızca yerel/test; HMAC imzalı dönüş).
- **Akış:** `InitiatePaymentAction` (sipariş kilidi, eski denemeleri "superseded", rezervasyon uzatma, sağlayıcı çağrısı transaction dışında), `HandlePaymentCallbackAction` (imza → bildirim kutusu → ödeme/sipariş kilitli işleme), `MarkPaymentSucceededAction` (tek "ödendi" yolu: tutar kontrolü, tek başarılı ödeme, onay, stok taahhüdü, geç ödeme/çift ödeme incelemeye), `MarkPaymentFailedAction`, `ConfirmBankTransferAction`.
- **Sipariş:** yeni durum "Onaylandı"; ödeme durumları "Havale bekleniyor", "Kapıda tahsil edilecek", "İnceleme gerekli". Kart 30 dk, havale 48 saat stok ayırır; kapıda ödeme doğrudan onaylı.
- **Mağaza:** ödeme adımında yöntem seçimi (kapıda ödeme ücreti toplama yansır), kart seçilince test ödeme sayfasına yönlendirme, sipariş sayfasında havale talimatı (IBAN kopyalama), kapıda ödeme notu, "Kartla öde / Ödemeyi tekrar dene", ödeme sonucu mesajları; imzalı sipariş bağlantısı.
- **Panel:** Ayarlar → Ödeme (yöntemler, kart sağlayıcısı, havale süresi, kapıda ödeme ücreti/sınırları), Banka hesapları (IBAN mod-97), sipariş ayrıntısında ödeme denemeleri, "Havaleyi onayla", "Kapıda tahsil edildi"; yeni yetki `manage payments`.
- **Düzeltmeler:** bildirim kanalı sütun genişliği; çift ödeme çakışmasında bellekteki modelin sıfırlanması; Rector'ün kaldırdığı parametreye göre çağrılar.
- **Tarayıcıda doğrulandı:** 12.500 ₺'lik siparişte kapıda ödeme gizli; kart → reddedildi → "Ödemeyi tekrar dene" → başarılı → sipariş TSB-2026-000002 "Onaylandı / Ödendi".
- **Testler:** 14 yeni ödeme testi (yönlendirme, başarılı dönüş, tekrar gelen bildirim, bozuk imza, tutar uyuşmazlığı, tekrar deneme, çift ödeme, kapıda ödeme ücreti ve rezervasyon, uygunluk kuralları, havale onayı, sipariş sayfasında IBAN, canlıda test sağlayıcısı yok, IBAN doğrulama, panel yetkileri). Toplam 184/184; Pint ✓, Larastan 0 hata.
- **Kalan:** iyzico ve PayTR sürücüleri (doğrulama + test anahtarları), iade işlemleri, müşterinin havale bildirimi formu, mutabakat işleri.

---

## 2026-11-30 — Faz 6: Sepet ve ödeme adımı

- **Şema:** müşteriler (K-012), 81 il, kargo yöntemleri, sepet ve satırları, ödeme oturumları, siparişler, sipariş satırları/adresleri/sözleşmeleri, sözleşme şablon sürümleri, sipariş numarası sayacı, durum geçmişi, stok rezervasyonları; `checkout` ve `legal` ayar grupları.
- **Sepet (`app/Domain/Cart`):** `CartResolver` (çerezde token, DB'de hash), `CartActions` (stok/yayın/adet sınırı, satır kilidi), `CartPricer` + `CartTotals` (tek fiyat noktası, satır bazında KDV, KDV dökümü, quote hash).
- **Kargo (`app/Domain/Shipping`):** `ShippingQuoter` — sabit, ağırlık kademeli, bölge/il; ücretsiz eşik, il kısıtı, min/maks tutar.
- **Ödeme adımı (`app/Domain/Checkout`):** `CheckoutService`, `AddressData`, `PlaceOrderAction` (idempotent, kilit sırası, yeniden fiyatlama + quote karşılaştırma, stok düşümü + rezervasyon, adres/ürün/sözleşme kopyası, durum geçmişi, `OrderPlaced` olayı).
- **Sipariş (`app/Domain/Order`):** `GenerateOrderNumberAction` (`TSB-2026-000001`), `RenderOrderAgreementsAction` (yer tutuculu şablon, hash), `ReleaseExpiredReservationsAction` (her dakika).
- **Doğrulama:** TCKN ve VKN algoritmaları, telefon normalizasyonu (+90), kurumsal fatura kuralları (`CheckoutRequest`).
- **Mağaza (Sade):** sepet sayfası, tek sayfa ödeme (il/kargo/hediye paketi değişince anlık toplam, sözleşme önizleme penceresi), sipariş onay sayfası (gizli bağlantı), başlıkta sepet sayacı, ürün sayfasında adetli "Sepete ekle"/"Ön sipariş ver".
- **Panel:** Kargo yöntemleri (TL girişli, hesaplayıcıya göre alanlar), Siparişler (salt okunur liste + ayrıntı, bekleyen sayısı rozeti).
- **Seed:** `CheckoutSeeder` — iller, Standart (79,90 ₺; 1.500 ₺ üzeri ücretsiz) ve Hızlı Kargo (il bazlı), sözleşme şablon TASLAKLARI.
- **İstek sınırları:** `cart` 60/dk, `checkout` 10/dk + 30/saat/IP.
- **Düzeltmeler:** il listesi ICU ile Türkçe sıralama; Rector'ün iki riskli kuralı kapatıldı.
- **Tarayıcıda doğrulandı:** sepete ekle → ödeme → sipariş `TSB-2026-000001` (İstanbul, ücretsiz kargo, stok ayrıldı).
- **Testler:** 29 yeni test (uçtan uca sipariş, idempotent, fiyat değişimi, stok yarışı, ücretsiz kargo/hediye paketi, il bazlı kargo, form doğrulamaları, gizli bağlantı, rezervasyon iadesi, misafir kapalı, istemci fiyatına güvenmeme, IDOR, panel yetkileri, TCKN/VKN/telefon). Toplam 170/170; Pint ✓, Larastan 0 hata.
- **Kalan:** ödeme yöntemi (Faz 7), üye sepeti/birleştirme (Faz 9), ilçe veri seti, desi hesabı, terk edilmiş sepet işi (Faz 12).

---

## 2026-11-30 — Faz 5: Tema sistemi ve mağaza önyüzü

- **Tema çekirdeği (`app/Support/Theme`):** `ThemeRepository` (keşif + doğrulama), `ThemeManager` (aktif tema, zincir, ayarlar, ana sayfa düzeni), `TokenCompiler` (beyaz listeli CSS değişkenleri, okunur buton yazı rengi, kontrast hesabı), `ThemeServiceProvider` (`theme::` ad alanı, `<x-theme::…>`, `@themeTokens`, `@themeAssets`), `ApplyTheme` middleware, `theme_setting()` yardımcısı.
- **Ayarlar:** `ThemeSettings` (aktif tema, tema başına değerler ve ana sayfa düzeni, revision); `UpdateThemeSettingsAction` (tek yazma yolu, temizleme, denetim kaydı).
- **Derleme:** her tema kendi CSS'i (`themes/*/assets/css/theme.css`, Vite otomatik bulur); ortak `resources/css/theme-core.css`; yazı tipleri @fontsource ile kendi sunucumuzdan.
- **Sade teması:** yerleşim, duyuru çubuğu, açılır menü + mobil menü, arama, alt bilgi; ana sayfa bölümleri (karşılama, güven unsurları, kategori vitrini, öne çıkanlar, yeni gelenler, metin); kategori/marka/arama listesi (özellik + varyant filtreleri, fiyat aralığı, sıralama, sayfalama); ürün sayfası (galeri, Alpine varyant seçici, stok durumu, özellikler, yorumlar, benzer ürünler); 404/500 ve bakım sayfası.
- **Zarif teması:** Sade'den türer; fildişi/ceviz/eski altın renkleri, Cormorant Garamond başlıklar, kendi ürün kartı ve hero, tema çevirisi.
- **Mağaza:** `StoreController`, `ProductQuery` (filtre, FULLTEXT arama, sıralama), `CategoryTree` (önbellekli menü, breadcrumb), veri sözleşmesi `ProductCard`/`ProductPage`/`Image`/`Seo`, bakım modu middleware'i, SEO + JSON-LD.
- **Panel:** Ayarlar → Tema (tema seçimi, ayar alanları manifestten otomatik, ana sayfa bölümleri sürükle-bırak).
- **Rotalar:** `/`, `/kategori/{slug}`, `/marka/{slug}`, `/urun/{slug}`, `/ara`; geliştirici durum sayfası `/durum`.
- **Düzeltmeler:** Vite yapılandırmasındaki yazı tipi eklentisi korunarak birleştirildi; menü önbelleğinde göreli adresler; Rector'ün bozduğu özyinelemeli menü fonksiyonu metoda taşındı; test başında tema ayarlarının tembel yüklenmesi.
- **Testler:** 24 yeni test (tema keşfi/doğrulama, zincir, ayar birleştirme, CSS enjeksiyonu, tema değiştirme, filtreler, arama, ürün sayfası, taslak gizleme, noindex, bakım modu, panelden tema kaydı). Toplam 141/141; Pint ✓, Larastan 0 hata.
- **Kalan:** canlı önizleme, slider/banner/bülten bölümleri, görsel zoom, `make:theme` komutu, otomatik erişilebilirlik testi.

---

## 2026-11-30 — Faz 4: Katalog (çekirdek)

- **Veri modeli:** 17 tablo — kategoriler (nested set), markalar, özellikler ve değerleri, ürünler, varyantlar, varyant eksen değerleri, stok hareketleri, fiyat geçmişi, ilişkili ürünler, rozetler, yorumlar; `catalog` ayar grubu.
- **Paketler:** `kalnoy/nestedset` 7.0, `symfony/html-sanitizer` 8.2, `filament/spatie-laravel-media-library-plugin` 5.12.
- **Domain (`app/Domain/Catalog`):** `SaveProductAction`, `GenerateVariantsAction`, `UpdateVariantPricingAction`, `RecordStockMovementAction`, `PublishProductAction`, `DeleteVariantAction`, `CategoryActions`, `ReviewActions`, `SyncProductAttributesAction`, `RefreshProductAggregatesAction`; `VariantPrice`; olaylar; `CatalogRuleViolation`, `InsufficientStockException`.
- **Ortak:** `MoneyCast`, `HasLocalizedTranslations`, `SlugGenerator` (Türkçe), `HtmlSanitizer`, `MoneyInput` form alanı.
- **Panel:** Ürünler (sekmeli form, varyant tablosu: oluştur/fiyat/stok düzelt/ayrıntı/varsayılan/sil; stok hareketleri), Kategoriler (girintili ağaç), Markalar, Özellikler (+ değerler), Rozetler, Yorumlar (moderasyon), Katalog ayarları; Katalog ve Düşük stok widget'ları; ürün varken para birimi kilidi.
- **Seed:** `CatalogAttributesSeeder` (12 tesbih özelliği + 5 rozet, canlıda da çalışır), `DemoCatalogSeeder` (yalnızca yerel), `DevelopmentAdminSeeder` (yalnızca yerel `admin@admin.com`).
- **Kararlar:** K-018 … K-025 (slug yalnızca Türkçe, CSV'de URL'den görsel yok — önerilerle ilerlendi).
- **Düzeltmeler:** Sıkı modda tembel yükleme hataları için ilişkiler açıkça yükleniyor; Livewire form durumuna `Money` girmesi engellendi; Rector'ün bozduğu bir satır düzeltildi.
- **Testler:** 40 yeni katalog testi (stok, olaylar, fiyat geçmişi, indirim tarihleri, KDV, varyant üretimi, slug, HTML temizleme, yayın kuralları, kategori kuralları, yorumlar, panel yetkileri, panelden ürün oluşturma/düzenleme). Toplam 117/117; Pint ✓, Larastan 0 hata.
- **Kalan:** CSV içe/dışa aktarma, ilişkili ürün ekranı, varyant görseli, indirim başlangıç/bitişini işleyen zamanlanmış görev, çok dilli giriş sekmeleri.

---

## 2026-11-29 — Faz 3: Yönetim paneli

- **K-012 kararı:** müşteriler ayrı `customers` tablosunda (kullanıcı onayı); Faz 6 ve 8 planları buna göre güncellendi.
- **Filament 5.12.1** kuruldu; panel `/yonetim` (`ADMIN_PATH`), Türkçe arayüz, kullanıcı başına TR/EN.
- **Güvenli giriş:** 2FA zorunlu (doğrulama uygulaması + kurtarma kodları), şifre sıfırlama, profil sayfası, giriş/başarısız giriş denetim kaydı (e-posta maskeli), `ADMIN_ALLOWED_IPS` (panel + Horizon, 404).
- **Marka:** panel adı, logo, favicon ayarlardan; ana renk `AdminSettings::primary_color` (yeni ayar grubu `admin`).
- **Ekranlar:** Ayarlar kümesi (Genel, Ticari, SEO, E-posta, Panel görünümü), Yöneticiler, Roller ve yetkiler matrisi, Aktivite kaydı (salt okunur), Dashboard widget'ları (Mağaza, Sistem, Son aktiviteler), menüde Horizon ve "Mağazayı görüntüle".
- **Domain:** `app/Domain/Administration` — `CreateAdminUserAction`, `UpdateAdminUserAction`, `SetAdminUserActiveAction`, `ResetAdminTwoFactorAction`, `LastSuperAdminGuard`. Kurallar Action'da (Süper Admin `Gate::before` nedeniyle).
- **Model:** `users` tablosuna `locale`, `is_active`, 2FA kolonları, `last_login_at`, soft delete; `User` → `FilamentUser`, MFA arayüzleri, `LogsActivity` (şifre/2FA alanları asla loglanmaz).
- **Komut:** `php artisan store:make-admin` (şifre gizli sorulur, komut satırında alınmaz).
- `Permissions::label()`, `Roles::assignableBy()` / `options()`; `UserPolicy`, `ActivityPolicy`.
- **Testler:** 37 yeni panel testi (erişim, 2FA zorunluluğu, yetki/IDOR, ayar doğrulamaları, yönetici kuralları, komut, giriş logu). Toplam 75/75; Pint ✓, Larastan 0 hata.
- **2FA yerelde kapatılabilir:** `ADMIN_REQUIRE_2FA=false` (yalnızca yerel `.env`'de; canlı ortamda bu ayardan bağımsız olarak 2FA her zaman zorunlu). Kullanıcı isteğiyle yerelde kapatıldı.
- **Yerel test hesabı:** `admin@admin.com` (Süper Admin, kullanıcı isteğiyle geçici zayıf şifre; yayın öncesi kaldırılacak — SECURITY.md kontrol listesine eklendi).
- **Not:** Filament'in `make:filament-settings-page` komutu bu sürümde hata verdi; ayar sayfaları elle yazıldı.

---

## 2026-11-29 — Faz 3–18 ayrıntılı planları

- 5 planlama ajanı ile Faz 3–18 için 16 ayrıntılı uygulama planı yazıldı → `docs/plans/` (dizin: `docs/plans/README.md`).
- Planlardan toplanan, kullanıcı onayı bekleyen kararlar → `docs/plans/ACIK-KARARLAR.md`.
- Tespit edilen çelişki: müşteri modeli (Faz 6 `users` varsayıyor; Faz 3 ve 9 ayrı `customers` tablosu öneriyor) — Faz 3 öncesi karar gerekli.
- Tespit edilen güvenlik notu: Süper Admin `Gate::before` ile her yetkiyi aldığından "son Süper Admin silinemez" gibi kurallar Policy yerine Action içinde uygulanacak.

---

## 2026-11-29 — Faz 2: Çekirdek mimari

- **Domain klasörleri:** `app/Domain/{Catalog,Cart,Checkout,Order,Customer,Payment,Shipping,Promotion,Content,Shared}`.
- **Para:** `Money` (kuruş integer, değişmez, yarım yukarı yuvarlama, `percentage`, `multiplyRatio`, `allocate`, TR biçim `₺1.299,90`), `Currency` enum, `VatCalculator` (KDV dahil fiyattan KDV ayırma, net/brüt).
- **Ayarlar** (`spatie/laravel-settings`, Redis önbellekli): `GeneralSettings`, `CommerceSettings`, `SeoSettings`, `MailSettings` + varsayılan değer migration'ı (`database/settings`).
- **Store servisi:** `App\Support\Store\Store` + `store()` ve `money()` yardımcıları. Uygulama ayarlara bu tek noktadan erişir (ileride multi-tenant geçişi için).
- **Roller:** `Roles` (Süper Admin, Yönetici, Editör, Destek) ve `Permissions` enum'ları, idempotent `RolesAndPermissionsSeeder`, Süper Admin için `Gate::before`. Horizon artık `view system` yetkisine bağlı.
- **Denetim:** `spatie/laravel-activitylog`; ayar değişiklikleri otomatik loglanıyor.
- **Medya / çeviri:** `spatie/laravel-medialibrary`, `spatie/laravel-translatable` kuruldu; `STORE_LOCALES`.
- **Site genişletme:** `SiteServiceProvider` → `sites/{STORE_CODE}/bootstrap.php` ve `lang/*.json` (bkz. `sites/README.md`).
- **Güvenlik varsayılanları:** geliştirmede `Model::shouldBeStrict()`, canlıda yıkıcı DB komutları kapalı, canlıda güçlü şifre kuralı + sızdırılmış şifre kontrolü.
- **Geçici ana sayfa:** "Altyapı önizlemesi" — mağaza ayarları, örnek fiyat/KDV, servis durumları ve plan ilerlemesi. Canlıda teknik ayrıntılar gizli.
- **Önizleme:** `.claude/launch.json` (`php artisan serve`, port 8000).
- **Düzeltme:** Rector, paketlerden yayınlanan bir migration'ı bozmuştu (`config(...) ?? 'settings'` → yanlış dönüşüm). Paket dosyaları orijinaline döndürüldü ve `rector.php`'de hariç tutuldu.
- **Planlama:** Faz 3–18 için ayrıntılı uygulama planları ajanlarla `docs/plans/` altına yazılıyor.
- **Doğrulama:** `composer check` temiz — Pint ✓, Larastan 0 hata, Pest 38/38.

---

## 2026-11-29 — Faz 1: Laravel kurulumu ve temel altyapı

- **Laravel 13.44.1** kuruldu (iskelet ayrı klasörde oluşturulup projeye taşındı; `docs/` ve `CLAUDE.md` korundu).
- Ortam: MySQL'de projeye özel `tesbih` kullanıcısı (rastgele şifre yalnızca `.env`'de) ve `tesbih_test` test veritabanı.
- Cache, kuyruk ve oturum Redis'te (predis); oturumlar şifreli.
- Türkçe: `APP_LOCALE=tr`, `laravel-lang/common` ile `lang/tr`, saat dilimi `Europe/Istanbul`.
- `config/store.php`: `STORE_CODE`, `STORE_THEME`, `STORE_CURRENCY`, `STORE_ORDER_PREFIX`, `ADMIN_PATH`.
- Kalite: Pest 5 (PHPUnit örnekleri Pest'e çevrildi, Feature testlerde `RefreshDatabase`), Larastan seviye 5, Pint, Rector (+ rector-laravel).
  - Composer betikleri: `check`, `lint`, `analyse`, `refactor`, `test`.
  - Rector iskelete uygulandı: `declare(strict_types=1)`, closure dönüş tipleri.
- Livewire 4.4, Laravel Horizon 5.52 (`/yonetim/horizon`; canlıda kapalı, Faz 3'te role bağlanacak).
- Loglar günlük dosya, 14 gün saklama.
- Node 20.15 Vite 8 için yetersizdi → nvm ile Node 26 LTS kuruldu, `.nvmrc` eklendi. (nvm `default` alias'ı zaten `lts/*` olduğundan terminaldeki varsayılan Node da 26 oldu.)
- Kök `README.md` yazıldı.
- **Doğrulama:** `composer check` temiz (Pint ✓, Larastan 0 hata, Pest 3/3), `npm run build` başarılı, `/` ve `/yonetim/horizon` 200 dönüyor.
- **Ertelendi:** Hata izleme (Sentry/Nightwatch) — servis seçimi gerekli, yayın öncesine bırakıldı.

---

## 2026-11-29 — Geliştirme ortamı kuruldu

**Faz 0**

- Mimari kararlar (K-002 … K-007) kullanıcı tarafından onaylandı → `DECISIONS.md`
- Homebrew ile kuruldu: PHP 8.6.0, Composer 2.11.3, MySQL, Redis 8.12
  - XAMPP'teki PHP 7.3 Laravel için eski olduğundan kullanılmıyor.
  - MySQL ve Redis `brew services` ile arka plan servisi olarak çalışıyor (girişte otomatik başlar).
  - Yerel MySQL `root` kullanıcısı şifresiz (yalnızca localhost). Faz 1'de projeye özel DB kullanıcısı açılacak.
- `tesbih` veritabanı oluşturuldu (utf8mb4_unicode_ci).
- `git init` (main dalı) ve `.gitignore` (`.env`, `vendor`, `node_modules`, build çıktıları hariç).

---

## 2026-11-29 — Proje başlangıcı ve planlama

**Faz 0**

- `docs/` klasörü oluşturuldu.
- Geliştirme planı yazıldı: 19 faz, adım adım kontrol listesi → `PLAN.md`
- Teknik mimari taslağı → `ARCHITECTURE.md`
- Tema sistemi tasarımı → `THEMES.md`
- Güvenlik ilkeleri ve yayın öncesi kontrol listesi → `SECURITY.md`
- Mimari karar kayıtları başlatıldı → `DECISIONS.md`
- Laravel, güvenlik ve tasarım için skill/plugin önerileri → `SKILLS.md`
- Proje kökünde çalışma kurallarını içeren `CLAUDE.md` oluşturuldu.

**Ortam tespiti:** Node.js v20.15.1 mevcut. PHP, Composer ve MySQL kurulu değil — Faz 0'da kurulacak.
