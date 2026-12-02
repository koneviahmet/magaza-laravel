# Faz 20 — Gelişmiş kurulum (web sihirbazı + yapay zekâ ile kurulum): uygulama planı

> Üst plan: [../PLAN.md](../PLAN.md) → Faz 20 · Durum: ⚪ Bekliyor · Ön koşul: Faz 17 (`store:install`, `Installer`, `Doctor`, `EnvWriter`)
> Kararlar: K-087 (tek kullanımlık kurulum belirteci)

## 1. Amaç

Yeni bir mağazayı **üç yoldan, aynı çekirdekle** kurulabilir yapmak:

| Yol | Kim için | Nasıl |
|---|---|---|
| **Web sihirbazı** `/kurulum` | Teknik olmayan kişi | WordPress kurulumu gibi adım adım ekranlar |
| **Yapılandırma dosyası** `install.json` | Yapay zekâ ajanı, betik, CI | `php artisan store:install --config=install.json` |
| **Kurulum API'si** `/kurulum/api/*` | Sunucuya SSH'sız erişen ajan | Belirteçle JSON istekleri (`curl`) |

Üçü de aynı `Installer` adımlarını çağırır; mantık tek yerde kalır (CLAUDE.md: Action/Support katmanı).

## 2. Güvenlik modeli (önce bu)

Web kurulumcusu, kurulmamış sunucuyu ilk bulanın ele geçirmesine yol açan klasik bir saldırı yüzeyidir. Kurallar:

1. **Tek kullanımlık belirteç (K-087):** `php artisan store:install-token` 32 baytlık rastgele belirteci **bir kez** gösterir; dosyada yalnızca özeti (`storage/app/install/token.hash`, `0600`) durur. Alternatif: `.env` `INSTALL_TOKEN` (otomasyon için). Belirteç yoksa `/kurulum` **404** döner.
2. **Kurulduktan sonra kalıcı kapanış:** `InstallSettings::installed_at` dolu **veya** `storage/app/install/installed.lock` varsa tüm `/kurulum*` yolları 404; belirteç silinir. Yeniden açmak için yalnızca sunucuda komut (`store:install-token --reopen`, canlıda yasak).
3. Belirteç denemesi IP başına 5/dk; sabit zamanlı karşılaştırma; başarılı girişte oturum yenilenir.
4. HTTPS değilse ve `APP_ENV=production` ise uyarı + onay; parola alanları asla geri doldurulmaz, loglanmaz, sonuç ekranında gösterilmez.
5. `.env` atomik yazılır, `0600`; yazılamıyorsa sihirbaz dosyanın içeriğini **gizli değerleri maskeleyerek** gösterip elle kopyalamayı önerir (WordPress `wp-config.php` yaklaşımı).
6. Kurulum API'si yalnızca `Authorization: Bearer <belirteç>`; CSRF dışı ama belirteç + hız sınırı + yalnızca JSON.
7. Testler: kurulu sitede her kurulum yolunun 404 döndüğü, belirteçsiz/yanlış belirteçle erişilemediği, parolanın yanıt/log/oturumda bulunmadığı.

## 3. Ön yükleme sorunu (uygulama henüz çalışamazken)

Kurulmamış sunucuda `.env`, `APP_KEY`, veritabanı ve Redis olmayabilir; normal ara katmanlar (çerez şifreleme, oturum, `HandleRedirects`, ayarlar, tema) veritabanına dokunur.

- **Kurulum çekirdeği:** `/kurulum` yolları ayrı ara katman grubunda (`installer`): dosya oturumu, dosya önbelleği, veritabanına dokunan global ara katmanlar bu grupta atlanır (`HandleRedirects`, bakım modu, tema `apply()` zaten hata yakalıyor — denetlenecek).
- **Anahtar yoksa:** `.env` yoksa `.env.example`'dan oluşturulur ve `APP_KEY` üretilir — yalnızca kurulum belirteci dosyası varken ve `installed.lock` yokken (`bootstrap/installer.php`, `public/index.php`'den önce değil; `AppServiceProvider` erken kancası).
- Sihirbazın kendi görünümleri **temadan bağımsız** (`resources/views/installer/*`, tek CSS, Alpine) — tema ayarları veritabanı ister.

## 4. Web sihirbazı adımları

Her adım ayrı POST + FormRequest; ilerleme oturumda (gizli değerler hariç, şifreli). Geri dönülebilir; her adım tekrar çalıştırılabilir.

| # | Ekran | İçerik | Doğrulama / eylem |
|---|---|---|---|
| 1 | **Hoş geldiniz** | Dil (TR/EN), belirteç girişi, "install.json yükle" (formları önceden doldurur) | Belirteç |
| 2 | **Sistem gereksinimleri** | PHP sürümü ve eklentiler, yazılabilir klasörler, ön yüz derlemesi, `storage:link`, bellek/yükleme sınırları, saat dilimi, HTTPS — `Doctor` ortam denetimleri; her eksik için düzeltme komutu (kopyala düğmesi) | "Tekrar denetle"; kritik eksikte ilerlenemez |
| 3 | **Veritabanı ve önbellek** | MySQL/MariaDB bilgileri → **bağlantı testi**; veritabanı yoksa (yetki varsa) oluştur seçeneği; boş değilse uyarı. Redis testi; yoksa `database`/`file` sürücülerine düşme seçeneği | Canlı bağlantı testi, `.env` yazımı |
| 4 | **Mağaza bilgileri** | Ad, site kodu (addan öneri), adres (tarayıcıdan algılanır), para birimi, diller, sipariş öneki, saat dilimi | `InstallContext` kuralları |
| 5 | **Tema** | Tema galerisi (ekran görüntüsü, açıklama, sürüm — Faz 21 ile zenginleşir), ana renk ve logo (isteğe bağlı) | Manifest geçerli |
| 6 | **Yönetici** | Ad, e-posta, parola (güç göstergesi, en az 12, sızmış parola denetimi `Password::uncompromised` — dış istek kapatılabilir), panel yolu (rastgele öneri) | |
| 7 | **İsteğe bağlı** | Demo veri / site kategori ağacı (`sites/{kod}/catalog`) · E-posta (SMTP + **test gönderimi**) · Ödeme sağlayıcısı seçimi (anahtarlar **panelde**, burada değil) · Turnstile anahtarları · dizinleme kapalı başlat | Test e-postası |
| 8 | **Kurulum** | Adım listesi ve canlı ilerleme: `.env` → anahtar → migration → temel veriler → ayarlar → yönetici → `storage:link` → kategori/demo → `optimize`. Her adım **ayrı istek** (zaman aşımı yok), hata olursa o adımdan devam | Adım günlüğü |
| 9 | **Tamamlandı** | Panel ve mağaza bağlantıları, `store:doctor` özeti (kalan uyarılar ve ne yapılacağı), "Kurulum yapılandırmasını indir" (gizli değerler çıkarılmış `install.json`), sonraki adımlar ([LAUNCH.md](../LAUNCH.md)); kurulumcu kilitlenir | Kilit |

## 5. Yapay zekâ / otomasyon ile kurulum

- **`install.json` şeması** (`docs/install.schema.json`, JSON Schema 2020-12): tüm alanlar, örnekler, açıklamalar. Gizli değerler dosyada değil ortam değişkeni adıyla: `"db": {"password_env": "DB_PASSWORD"}`.
- **`store:install --config=install.json [--dry-run]`:** şemayı doğrular, `--dry-run` hiçbir şey yazmadan planı ve denetim sonuçlarını basar; `--json` makine okur çıktı (her adım: `ok|skipped|failed`, süre, mesaj). Çıkış kodları belgelenir.
- **Kurulum API'si:** `GET /kurulum/api/status` (kurulu mu, hangi adımlar tamam), `POST /kurulum/api/check` (gereksinim + bağlantı testleri), `POST /kurulum/api/install` (install.json gövdesi; adımları sırayla çalıştırır, adım adım sonuç), `GET /kurulum/api/doctor`. Hepsi belirteçli.
- **`docs/INSTALL.md`** (insan ve ajan için tek kaynak): ön koşullar, üç yolun komutları, beklenen çıktılar, doğrulama (`store:doctor --json` → `"hata"` yoksa başarılı), sık hatalar ve çözümleri. Kök dizinde **`AGENTS.md`**: ajanlar için kısa talimat ("önce INSTALL.md oku; gizli değerleri sohbete yazma; ödeme anahtarlarını girme; doğrulamayı doctor ile yap").
- **Sunucu hazırlama betiği** `deploy/provision-ubuntu.sh` (Ubuntu 24.04, idempotent): PHP 8.x + eklentiler, Composer, Node, nginx, MySQL, Redis, supervisor, certbot, güvenlik duvarı (22/80/443), ayrı sistem kullanıcısı; sonunda `store:install-token` çıktısını verir. Her adım `--dry-run` ile listelenebilir.

## 6. Uygulama adımları

| # | İş |
|---|---|
| 20.1 | Kurulum durumu ve belirteç: `InstallState` (kurulu mu, kilit, belirteç özeti), `store:install-token`, `InstallerGate` ara katmanı, 404 davranışı + testler |
| 20.2 | Kurulumsuz ön yükleme: `installer` ara katman grubu, veritabanı olmadan açılan sayfa, `.env`/anahtar üretimi + testler (veritabanı yokken istek) |
| 20.3 | `Installer` adımlarını tek tek çağrılabilir ve sonuç döndürür hâle getirme (`InstallStep` arayüzü, adım kayıt defteri, devam ettirilebilirlik) — CLI de bunu kullanır |
| 20.4 | Sihirbaz ekranları 1–4 (karşılama, gereksinimler, veritabanı testi, mağaza bilgileri) |
| 20.5 | Sihirbaz ekranları 5–7 (tema galerisi, yönetici, isteğe bağlılar, SMTP testi) |
| 20.6 | Kurulum çalıştırma ekranı (adım adım istekler, ilerleme, hata/yeniden dene) ve tamamlandı ekranı + kilit |
| 20.7 | `install.json` şeması, `store:install --config/--dry-run/--json` |
| 20.8 | Kurulum API'si + `docs/INSTALL.md` + `AGENTS.md` |
| 20.9 | `deploy/provision-ubuntu.sh` (kuru çalıştırma ile doğrulama; gerçek sunucuda deneme kullanıcıda) |
| 20.10 | Tarayıcıda uçtan uca deneme (boş veritabanıyla), güvenlik incelemesi, dokümanlar, `composer ci` |

## 7. Kabul kriterleri

1. Boş bir veritabanı ve `.env`'siz bir kopyada, yalnızca tarayıcıyla kurulum tamamlanıyor; sonunda panele girilebiliyor ve `store:doctor` ortam hatası vermiyor.
2. Aynı kurulum `store:install --config=install.json` ve API ile, insan müdahalesi olmadan yapılabiliyor.
3. Kurulu sitede `/kurulum*` her zaman 404; belirteçsiz erişim yok; parolalar hiçbir çıktıda yok.
4. Yarıda kalan kurulum kaldığı adımdan devam ediyor.
5. `composer ci` temiz; yeni testler: belirteç, kilit, ön yükleme, adım devamı, API, şema doğrulama.
