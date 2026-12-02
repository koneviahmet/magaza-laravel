# Güvenlik İlkeleri

E-ticaret sitesi ödeme, kişisel veri ve para ile çalışır. Aşağıdaki kurallar her geliştirmede uygulanır.

## Temel kurallar

| Konu | Kural |
|---|---|
| Kart verisi | **Asla** bizim sunucumuza gelmez/saklanmaz. Ödeme sağlayıcının 3D/iFrame/token akışı kullanılır. |
| Girdi doğrulama | Her istek `FormRequest` ile doğrulanır; toplu atama için `$fillable` açıkça tanımlanır. |
| Yetkilendirme | Her kaynak Policy ile korunur. Müşteri yalnızca kendi sipariş/adresine erişir (IDOR). |
| SQL | Yalnızca Eloquent / Query Builder bağlamalı sorgular; ham sorguda bağlama zorunlu. |
| XSS | Blade `{{ }}`; `{!! !!}` yalnızca `HtmlSanitizer` (symfony/html-sanitizer) ile kaydedilmiş zengin metinde veya `JSON_HEX_TAG`'li JSON-LD'de. Yorumlar düz metin. Nonce tabanlı CSP; satır içi olay özniteliği (`onclick=` vb.) kullanılmaz. |
| CSRF | Laravel CSRF tüm formlarda; ödeme callback rotaları istisna ama **imza doğrulamalı**. |
| Fiyat bütünlüğü | Sepet/checkout fiyatları her zaman sunucuda yeniden hesaplanır; istemciden gelen fiyat kullanılmaz. |
| Ödeme callback | İmza + tutar + sipariş eşleşmesi + idempotency kontrolü. |
| Oturum | `secure`, `httpOnly`, `SameSite=Lax` çerezler; girişte oturum yenileme. |
| Şifreler | bcrypt/argon2; sızdırılmış şifre kontrolü (`Password::uncompromised()`). |
| Müşteri | İsteğe bağlı TOTP 2FA (Hesabım → Güvenlik): kodla onaylı kurulum, şifreli gizli anahtar/kurtarma kodları, kod denemesi sınırı, açma/kapatmada e-posta (19.10). |
| Admin | 2FA zorunlu, giriş denemesi sınırı, isteğe bağlı IP kısıtlaması, değiştirilebilir panel yolu. |
| Dosya yükleme | MIME + uzantı doğrulama, boyut sınırı, SVG yüklemesi kapalı (veya temizlenmiş). |
| Gizli anahtarlar | `.env` depoya girmez; ödeme anahtarları şifreli ayar olarak saklanır. |
| Bağımlılıklar | `composer audit` ve `npm audit` CI'da her push'ta. |
| Loglama | Kişisel veri ve token loglanmaz; kritik admin işlemleri aktivite kaydına yazılır. |

## Rate limiting hedefleri

| Uç nokta | Sınır |
|---|---|
| Giriş | 5 / dakika / IP+e-posta |
| Kayıt | 5 / saat / IP (+ Turnstile) |
| Şifre sıfırlama | 5 / 15 dk / IP (+ Turnstile) |
| Kupon uygulama | 10 / dakika / oturum |
| Checkout / ödeme başlatma | 10 / dakika / oturum |
| Arama | 60 / dakika / IP |

## Sepet ve ödeme (Faz 6)

- Sepet çerezi rastgele 64 karakter, httpOnly, SameSite=Lax; veritabanında yalnızca SHA-256'sı.
- İstemciden yalnızca varyant kimliği ve adet gelir; tüm tutarlar sunucuda `CartPricer` ile hesaplanır. Onaylanan tutarın özeti (quote hash) sipariş anında yeniden hesaplananla karşılaştırılır.
- Sipariş sayfası gizli bağlantıyla (48 karakter token, DB'de hash); yanlış token 404 (varlığı sızdırmaz).
- Ödeme oturumundaki adresler ve siparişteki TCKN şifreli; sipariş modelinde IP/token gizli alan.
- Sözleşme metinleri değiştirilemez (model olayı) ve hash'li.

## Ödeme (Faz 7)

- Kart verisi sunucumuza hiç gelmez (barındırılan ödeme sayfası); yalnızca son 4 hane saklanır.
- Dönüş/bildirim rotaları CSRF istisnalı ama imza doğrulaması zorunlu (`hash_equals`); geçersiz imza → 400, durum değişmez.
- Bildirim kutusu `(gateway, idempotency_key)` benzersiz: aynı bildirim iki kez işlenmez.
- Tutar sipariş toplamıyla birebir eşleşmezse sipariş ödenmiş sayılmaz, "inceleme gerekli" olur.
- Bir siparişte tek başarılı ödeme (`succeeded_order_id` benzersiz).
- Sağlayıcı etkileşimleri maskelenerek kaydedilir (kart, token, imza, telefon, kimlik).
- Test ödeme sağlayıcısı canlı ortamda kayıtlı değildir (testle doğrulandı).
- iyzico: sonuç tarayıcıdan değil, token ile sunucudan sorgulanır; yanıt imzası doğrulanır. PayTR: bildirim hash'i doğrulanır, yanıt yalnızca "OK".
- Sağlayıcı anahtarları şifreli saklanır, panel formuna geri gönderilmez.
- Faz 14: CSP'de PayTR iFrame (`www.paytr.com`) ve iyzico yönlendirmesi için izinler eklenmeli.

## Sipariş yönetimi (Faz 8)

- Durum geçişleri yalnızca `TransitionOrderStatusAction` üzerinden, satır kilidiyle ve aktör iznine göre (müşteri hazırlanmaya başlamış siparişi iptal edemez).
- Müşteri iptal/iade işlemleri: erişim anahtarı veya sayfayı açmış oturum izni gerekir; yetkisiz istek 404 (varlık sızmaz). FormRequest ile doğrulama, iade adedi kilitli kontrolle aşılamaz.
- Misafir sipariş takibi: tek tip hata mesajı, IP başına dakikada 5 / saatte 30 deneme, başarıda süreli imzalı bağlantı.
- Kargo takip bağlantısı yalnızca panelde girilen `https://` şablonundan; takip no URL kodlanır.
- Yazdırma sayfaları `view orders`, sipariş işlemleri `manage orders`, iade kaydı ayrıca `manage payments` yetkisi ister.
- Sipariş görüntüleme ekranı model alanlarını Livewire durumuna koymaz (`mutateFormDataBeforeFill` boş döner).
- Müşteri notları ve iade açıklamaları HTML'den arındırılır; Blade kaçışıyla gösterilir.

## Müşteri hesabı (Faz 9)

| Uç | Sınır |
|---|---|
| `POST /giris` | 5/dk (e-posta+IP), 20/saat (e-posta) |
| `POST /kayit` | 5/saat (IP) |
| `POST /sifremi-unuttum` | 5/15 dk (IP) + broker 60 sn |
| `POST /sifre-sifirla` | 10/15 dk (IP) |
| `POST /hesabim/eposta-dogrulama/gonder` | 3/10 dk (IP) |
| `GET /hesabim/gizlilik/verilerim` | 5/saat |

- Ayrı guard: personel oturumu müşteri sayfalarını, müşteri oturumu paneli açamaz (testli).
- Girişte oturum kimliği yenilenir; askıya alınmış/silinmiş hesap genel hata alır; askıya alınan hesabın açık oturumu `EnsureCustomerIsActive` ile düşer.
- Şifre değişince/sıfırlanınca `remember_token` yenilenir, diğer cihazlar çıkış yapar.
- Adres, sipariş ve favoriler yalnızca müşterinin ilişkisi üzerinden sorgulanır (başkasınınki → 404).
- `status`, `email_verified_at`, `marketing_opt_in_at` toplu atanamaz.
- Gizlilik sayfaları şifre onayı ister (15 dk); veri indirme yalnızca kendi verisini içerir, `Cache-Control: no-store`.
- Panelde şifre görülemez/atanamaz; telefon yetkisize maskeli; müşteri/sipariş görüntüleme ekranları Livewire durumuna model verisi koymaz.

## Kampanya ve kuponlar (Faz 10)

- İndirim her zaman sunucuda motorla yeniden hesaplanır; istemciden tutar/indirim alınmaz. Sipariş anında yeniden hesap + quote hash karşılaştırması.
- Kupon denemesi: 10/dk (oturum), 30/saat (IP), 20/saat (müşteri). Var olmayan, pasif, süresi dolmuş, başkasına özel kod → aynı mesaj.
- Limitler (toplam, kod başı, müşteri başı, ilk sipariş) sipariş transaction'ında kilitle kontrol edilir; misafir limiti e-posta özetiyle (sha256).
- Toplu kodlar `random_int` ile, 31 karakterli alfabe, en az 8 karakter.
- Kampanya yönetimi yalnızca `manage promotions` yetkisi; değişiklikler denetim kaydına (`promotions`) yazılır.

## İçerik ve pazarlama (Faz 11)

- Sayfa/yazı gövdesi kaydederken `HtmlSanitizer` ile temizlenir (yalnızca izinli etiketler, bağlantılar https/mailto, `rel="noopener nofollow"`).
- Menü ve yönlendirme hedefleri yalnızca site içi yol (`/…`, `//` değil) veya `https://` — `javascript:` ve açık yönlendirme engelli.
- Ürün beslemesi adresi 32 karakterlik gizli anahtar içerir (`hash_equals`), kapalıyken 404, `X-Robots-Tag: noindex`.
- İletişim ve bülten: tuzak alanı, IP başına 3/dk ve 10/saat; IP yalnızca özet (sha256 + uygulama anahtarı) olarak saklanır.
- Ölçüm etiketleri onaysız yüklenmez; kimlikler düzenli ifadeyle doğrulanır.

## Bildirimler (Faz 12)

- E-postadaki müşteri/ürün metinleri kaçışlı (HTML tablo `e()`, Markdown özel karakterleri etkisiz); bağlantılar imzalı ve süreli.
- Kart ödemesinde teyit ödeme doğrulanınca gider (ödenmemiş denemeye e-posta yok).
- SMS kimlik bilgileri şifreli ayar, formda geri gösterilmez; Netgsm'e bilgilendirme iletisi `iysfilter: 0` ile.
- Stok alarmı ve bülten misafirde onaylı (başkası adına talep engeli); terk edilmiş sepet yalnızca ticari ileti izniyle.
- Gönderim kaydında alıcı maskeli; 1 yıl sonra silinir.
- E-posta önizleme yalnızca `manage settings` yetkisiyle, gönderim yapmaz.

## Yasal uyum (Faz 13)

- Yasal metinler kaydederken temizlenir; yayınlanan sürüm değişmez (model kilidi + içerik özeti).
- Rıza kayıtları yalnızca eklenir; kişi e-postası düz değil özet (sha256) olarak, IP özet olarak saklanır.
- Çerez tercihi çerezi şifrelenmez (kişisel veri içermez), `SameSite=Lax`, canlıda `Secure`; kararsız/eski sürüm = tüm isteğe bağlı çerezler kapalı.
- KVKK başvuru formu: tuzak alanı + hız sınırı; panelde yalnızca `manage customers`.
- Periyodik imha haftalık; siparişler ve sözleşme kopyaları korunur.

## Sertleştirme (Faz 14)

| Başlık | Değer |
|---|---|
| Content-Security-Policy (mağaza) | `default-src 'self'`; `script-src 'self' 'nonce-…' 'unsafe-eval'` (+ onaya bağlı GA/GTM/Meta, Turnstile, PayTR); `style-src 'self' 'nonce-…'`; `object-src 'none'`; `frame-ancestors 'self'`; `form-action 'self'`; canlıda `upgrade-insecure-requests` |
| Content-Security-Policy (panel) | `base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self'` |
| Strict-Transport-Security | canlıda ve HTTPS'te `max-age=31536000; includeSubDomains` (`SECURITY_HSTS_MAX_AGE` ile ilk hafta düşük tutulabilir) |
| Diğer | `nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, `COOP: same-origin` |

- **Yeni şablon/tema yazarken:** satır içi `<script>`/`<style>` etiketlerine `nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"` ekleyin; `onclick=` gibi öznitelikler yerine Alpine (`@click`) kullanın. Testler (SecurityHardeningTest) bunu yakalar.
- **Turnstile:** `TURNSTILE_ENABLED=true` + site/gizli anahtar; korunan formlar `VerifyTurnstile` ara katmanı ve `theme::partials.turnstile` bileşeni.
- **Vekil/CDN:** `TRUSTED_PROXIES` (ör. Cloudflare IP aralıkları) — doğru ayarlanmazsa hız sınırları ve yönetici IP kısıtı tek IP'ye göre çalışır.
- **Yedek:** `BACKUP_ARCHIVE_PASSWORD` (yedekten ayrı saklanır), `BACKUP_DISKS=backups,s3` gibi en az bir uzak hedef, `BACKUP_NOTIFICATION_EMAIL`. Geri yükleme: arşivi şifreyle aç → `db-dumps/*.sql` içe aktar → `storage/app/public` dosyalarını geri koy → `php artisan storage:link`.
- **Mimari testler:** uygulamada `dd`/`dump`/`eval`/`exec`/`unserialize` vb. yok; kampanya motoru saf; alan katmanı istek okumaz (ödeme sürücüleri ve sepet çözümleyici bilinçli istisna).

## Yayın öncesi kontrol listesi

> Maddelerin çoğu `php artisan store:doctor` ile otomatik denetlenir (canlıda engeller hata verir; dağıtım iş akışı da çalıştırır).

- [ ] `APP_DEBUG=false`, `APP_ENV=production`
- [ ] HTTPS zorunlu, HSTS açık
- [ ] Güvenlik başlıkları test edildi (securityheaders.com)
- [ ] Ödeme sağlayıcı canlı modda, test anahtarları kaldırıldı; `card_gateway` ayarı `fake` DEĞİL
- [ ] Örnek banka hesabı (TR33 0006 …) silindi, gerçek IBAN girildi
- [ ] Admin hesaplarında 2FA aktif (`ADMIN_REQUIRE_2FA` canlıda etkisizdir, yine de `.env`'de `true` olmalı)
- [ ] Sözleşme şablonları ve tüm yasal metinler hukukçu onaylı ve **yayınlandı** (KVKK aydınlatma, çerez politikası, iptal/iade, kullanım koşulları, ticari ileti onay metni)
- [ ] `Ayarlar → Yasal` satıcı bilgileri (unvan, MERSİS, ETBİS, KEP) ve saklama süreleri dolduruldu
- [ ] VERBİS ve ETBİS kayıtları (yazılım dışı) yapıldı; İYS'ye marka kaydı ve izinlerin bildirimi planlandı
- [ ] Zamanlayıcı çalışıyor (`schedule:work` / cron) — rezervasyon iadesi her dakika
- [ ] Geliştirme hesabı `admin@admin.com` silindi/pasifleştirildi (zayıf şifre, yalnızca yerel test için)
- [ ] Deneme müşterisi `musteri@example.com` (`DemoCustomerSeeder`) silindi
- [ ] Deneme kampanyaları (`HOSGELDIN10`, "2. ürüne %50") ve örnek içerik gözden geçirildi
- [ ] `Ayarlar → SEO → dizinlemeye izin ver` açıldı; robots.txt ve sitemap.xml kontrol edildi; Search Console'a sitemap gönderildi
- [ ] Gerçek e-posta gönderimi (`MAIL_MAILER`, SPF/DKIM/DMARC) ve kuyruk (Horizon) çalışıyor — sipariş, doğrulama, sıfırlama e-postaları denendi
- [ ] SMS sürücüsü "log"tan gerçek sağlayıcıya alındı, onaylı gönderici adıyla deneme SMS'i gönderildi
- [ ] Ayarlar → E-posta'da yönetici bildirim adresleri girildi
- [ ] Yedekleme çalışıyor ve geri yükleme denendi
- [ ] `composer audit` / `npm audit` temiz
- [ ] CSP canlıda birkaç gün `CSP_REPORT_ONLY=true` + `CSP_REPORT=true` ile izlendi, ihlal yoksa zorunlu moda alındı
- [ ] `SECURITY_HSTS` açık (önce düşük `max-age` ile), `SESSION_SECURE_COOKIE=true`, `TRUSTED_PROXIES` CDN aralıklarıyla dolu
- [ ] Turnstile anahtarları girildi ve formlar denendi
- [ ] `BACKUP_ARCHIVE_PASSWORD` ve uzak yedek diski tanımlı; `store:restore-drill --import` ile geri yükleme provası yapıldı ([RUNBOOK-RESTORE.md](RUNBOOK-RESTORE.md))
- [ ] `bash deploy/smoke.sh https://<alan-adi>` temiz
- [ ] Güvenlik incelemesi (skill/plugin) çalıştırıldı, bulgular kapatıldı
- [ ] Hata sayfaları bilgi sızdırmıyor
- [ ] `storage/` ve `.env` web'den erişilemiyor

## Faz 19 güvenlik incelemesi (2026-12-01)

| Konu | Durum |
|---|---|
| Sağlayıcı iadesi | Yalnızca ödeme yönetme yetkisi; kilit altında tutar üst sınırı ve tek bekleyen iade; belirsiz sonuçta otomatik tekrar yok (K-090); istek/yanıt maskelenmiş kayıtlı |
| CSV dışa/içe aktarma | Formül enjeksiyonu (`=`, `+`, `-`, `@`) kaçışlanır; içe aktarmada görsel yolları klasör dışına çıkamaz, URL'den indirme yok (K-024) |
| E-posta içeriği | Müşteri/ziyaretçi metinleri ve panel metinleri Markdown/HTML olarak işlenmez (önceden var olan bağlantı enjeksiyonu kapatıldı) |
| Müşteri 2FA | Kodla onaylı kurulum, şifreli gizli anahtar, kurtarma kodları bir kez gösterilir, deneme sınırı, açma/kapatma e-postası |
| Oturum | Silinmiş müşterinin oturumdaki kimliği kayıtlara yazılmaz (`user()` üzerinden) |
| Kampanya sayfaları | Kupon kodları gösterilmez; rozet yalnızca kesin uygulanacak indirimde (K-089) |
| Statik analiz | Larastan 7, bastırma/baseline yok |

## Kurulum sihirbazı ve API'si (Faz 20, K-087)

- Yalnızca kurulmamış sitede ve tek kullanımlık belirteçle (diskte SHA-256 özeti, 0600; ya da en az 24 karakter `INSTALL_TOKEN`); sabit zamanlı karşılaştırma, IP başına 5 deneme/dk; başarılı girişte oturum yenilenir.
- Kurulum bitince `installed.lock` + kurulum kaydı → tüm `/kurulum*` yolları 404; "tamamlandı" sayfası yalnızca kurulumu yapan oturuma bir kez. `store:doctor` artık belirteç/`INSTALL_TOKEN` kalmışsa uyarır.
- Web formları CSRF'li; API yalnızca `Authorization: Bearer`, dakikada 30 istek, oturumsuz.
- `.env`'e yazılan her değer doğrulanır (satır sonu reddi, veritabanı adı beyaz listesi) ve `EnvWriter` ile kaçışlanır; dosya atomik yazılır, 0600.
- Parolalar yanıtlarda, ilerleme kaydında ve indirilen `install.json`'da yer almaz (yalnızca ortam değişkeni adı).

## Tema sistemi v2 (Faz 21, K-085, K-086)

| Konu | Önlem |
|---|---|
| Temadaki PHP | Yalnızca `theme.php` → `ThemeContext` (kanca, composer, kısa kod). `ThemeCodeScanner` (PHP belirteç ayrıştırıcı) model, Action (salt okunan iki yardımcı hariç), kurulum, `DB`/`Http`/`Storage`/`File`/`Mail` statik çağrıları, yazma yöntemleri, kabuk/dosya/ağ fonksiyonları, `env()`, süper globaller, `include`/`eval` kullanımını reddeder; Blade `@php` blokları da taranır. Paket kurulumunda, `theme:validate`'te ve testte (tüm çekirdek temalar) çalışır. Tarayıcı bir **kod incelemesi aracıdır**, kum havuzu değildir: zip yükleme bu yüzden varsayılan kapalı ve yalnızca Süper Admin. |
| Zip paketi | `THEMES_ALLOW_UPLOAD=false` varsayılan; Süper Admin; 20 MB; yol geçişi, mutlak yol, gizli dosya, sembolik bağlantı, izinsiz uzantı (svg, php…) reddi; çekirdek tema kodu kullanılamaz; `requires.core` denetimi; geçici klasörde doğrulanıp sonra taşınır. |
| Tema varlıkları | `/tema-varlik/{tema}/{yol}` yalnızca **kurulu** temalarda, `realpath` ile tema klasörü içinde, izinli uzantılar (css, js, font, görsel); `theme.json`, PHP, Blade sunulmaz. |
| Kancalar | Eylem çıktısındaki düz metin kaçışlanır; süzgeçler yalnızca sunum verisi taşır; `product.card` fiyat/stok değiştirirse yok sayılır. Tema değişince tema kayıtları silinir (önizleme sızmaz). |
| Bloklar | Ayarlar `block.json` şemasıyla beyaz listeden temizlenir (URL yalnızca site içi/https, görsel yalnızca `blocks/` ya da https, zengin metin `HtmlSanitizer`); ham HTML bloğu yalnızca Süper Admin; bir blok hatası sayfayı düşürmez; önbellek yalnızca "herkes" kitlesinde. Video bloğu yalnızca youtube-nocookie/Vimeo (CSP `frame-src`). |
| Kısa kodlar | Yalnızca kayıtlı adlar; öznitelik sayısı/uzunluğu ve iç içe derinlik sınırlı; temizlenmiş HTML üzerinde çalışır; URL'ler `BlockSanitizer::url`. |
| Canlı önizleme | İmzalı, süreli bağlantı; yalnızca başlatan yöneticinin oturumunda; taslak değerler kaydedilmeden önce temizlenir; önizleme yanıtı `noindex` ve CSS önbelleğine yazılmaz. |
| Şablon hiyerarşisi | Aday adlar `[a-z0-9._-]` dışında atılır; kullanıcı girdisi görünüm yolu olamaz. |

## Eklenti sistemi (Faz 22, K-092, K-093) — güvenlik incelemesi (2026-12-01)

| Konu | Önlem / kabul edilen risk |
|---|---|
| Eklenti kodu | **Tam yetkili PHP** (kum havuzu yok). Zip yükleme varsayılan kapalı (`PLUGINS_ALLOW_UPLOAD`), yükleme/etkinleştirme/kaldırma yalnızca Süper Admin, her işlem aktivite kaydında. `store:doctor` kod yükleme bayrakları açıksa uyarır. |
| Paket | Temalarla aynı `PackageArchive` hattı (yol geçişi, mutlak yol, gizli dosya, sembolik bağlantı, uzantı listesi — `phar`/`svg` yok —, dosya sayısı ve boyut sınırı); depo içi eklenti kodu kullanılamaz; geçici klasörde doğrulanıp taşınır. |
| Ad alanı / yükleyici | Sağlayıcı `Plugins\{Studly}\` dışında olamaz; eklenti yükleyicisi yalnızca kendi ad alanını `src/`'ye eşler, Composer yükleyicisinden sonra çalışır (çekirdek sınıf gölgelenemez). |
| Veritabanı | Migration yalnızca eklentinin klasöründen; `plg_{slug}_` dışı tabloya `Schema::create/table/drop/rename` ve ham SQL reddedilir (kod incelemesi aracı — eklenti yine de güvenilir kod). Kaldırma yalnızca devre dışıyken, onaylı. |
| Ayarlar | Şemadan beyaz liste; `secret` alanlar `APP_KEY` ile şifreli, panelde geri gösterilmez, günlüğe yalnızca anahtar adları yazılır. |
| Dayanıklılık | Yükleme/boot hatası → otomatik kapatma + yönetici bildirimi; tema/eklenti kanca dinleyicisi hatası yalnızca o dinleyiciyi atlar (raporlanır); `PLUGINS_SAFE_MODE` ile hiçbir eklenti yüklenmez; CLI ile kurtarma. |
| İzinler | `plugin.{slug}.{anahtar}`; Süper Admin'de her zaman, diğer rollere yalnızca kodla; kaldırmada silinir. |
| Örnek `webhook` | SSRF: yalnızca https, herkese açık IP (özel/ayrılmış aralık reddi), çözülen IP isteğe sabitlenir (DNS rebinding), yönlendirme izlenmez, 5 sn zaman aşımı. Gövde HMAC-SHA256 imzalı; kişisel veri gönderilmez; gizli anahtar kuyruk yükünde taşınmaz. |
| Kabul edilen risk | Eklenti kodu çekirdek tablolara Action dışında yazabilir, dış istek yapabilir — bu bir **kod incelemesi** konusudur (yalnızca güvenilen eklenti). Rota önbelleği açıkken eklenti rotaları `route:cache` ile yenilenir. |

