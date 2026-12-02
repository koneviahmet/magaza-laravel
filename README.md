# Mağaza — Çok siteli Laravel e-ticaret altyapısı

Tek kod tabanından birden fazla mağaza sitesi çıkaran, **WordPress tarzı tema ve eklenti** sistemli e-ticaret altyapısı. İlk site: tesbih mağazası.

- **Yığın:** Laravel 13 · PHP 8.3+ · MySQL 8 · Redis · Filament 5 (yönetim paneli) · Alpine.js + Tailwind 4 (mağaza) · Pest · Larastan (seviye 7)
- **Özellikler:** katalog (varyant, stok, toplu içe/dışa aktarma), sepet ve ödeme (iyzico, PayTR, havale, kapıda ödeme), sipariş/iade/kargo, kampanya ve kupon motoru, müşteri hesabı (2FA), içerik/blog/SEO, e-posta/SMS bildirimleri, KVKK/mesafeli satış, tema sistemi (kancalar, bölgeler, bloklar, canlı önizleme), eklenti sistemi, web kurulum sihirbazı.
- **Dokümantasyon:** [docs/](docs/README.md) — plan, mimari, kararlar, güvenlik, dağıtım.

> **Yapay zekâ ajanı mısınız?** Bu dosyayı baştan sona okuyun ve **Bölüm 2**'yi sırasıyla uygulayın. Her adımın sonunda "Doğrula" satırındaki komutu çalıştırıp beklenen çıktıyı görmeden sonraki adıma geçmeyin. Canlı sunucu kurulumu için **Bölüm 3** ve [AGENTS.md](AGENTS.md).

---

## İçindekiler

1. [Hangi kurulum?](#1-hangi-kurulum)
2. [Yeni bilgisayarda geliştirme ortamı (adım adım)](#2-yeni-bilgisayarda-geliştirme-ortamı-adım-adım)
3. [Canlı sunucuya kurulum](#3-canlı-sunucuya-kurulum)
4. [Günlük geliştirme](#4-günlük-geliştirme)
5. [Proje yapısı](#5-proje-yapısı)
6. [Tema ve eklenti sistemi](#6-tema-ve-eklenti-sistemi)
7. [Yapılandırma (.env)](#7-yapılandırma-env)
8. [Sorun giderme](#8-sorun-giderme)
9. [Yapay zekâ ajanları için kurallar](#9-yapay-zekâ-ajanları-için-kurallar)

---

## 1. Hangi kurulum?

| Amaç | Yol |
|---|---|
| Kendi bilgisayarında geliştirmek / denemek | **Bölüm 2** (bu dosya) |
| Boş Ubuntu sunucuya yeni mağaza kurmak | **Bölüm 3** → [docs/INSTALL.md](docs/INSTALL.md) |
| Var olan siteyi güncellemek | [docs/DEPLOY.md](docs/DEPLOY.md) (`deploy/deploy.sh`, `php artisan store:update`) |
| Yayına almadan önce yapılacaklar | [docs/LAUNCH.md](docs/LAUNCH.md) |

---

## 2. Yeni bilgisayarda geliştirme ortamı (adım adım)

Hedef: `http://localhost:8000` adresinde demo ürünlerle çalışan mağaza, `http://localhost:8000/yonetim` adresinde yönetim paneli ve yeşil test paketi.

### 2.1 Gereksinimler

| Araç | Sürüm | macOS (Homebrew) | Ubuntu/Debian |
|---|---|---|---|
| PHP | **8.3 veya üstü** | `brew install php` | `sudo apt install php8.3-cli php8.3-{mysql,intl,gd,zip,bcmath,mbstring,curl,xml,redis}` (gerekirse `ppa:ondrej/php`) |
| PHP eklentileri | intl, bcmath, gd, pdo_mysql, mbstring, exif, sodium, fileinfo, zip, curl, openssl, pcntl | Homebrew PHP'de hazır | yukarıdaki paketler |
| Composer | 2.x | `brew install composer` | [getcomposer.org](https://getcomposer.org/download/) |
| MySQL | 8.0+ (ya da MariaDB 10.6+) | `brew install mysql && brew services start mysql` | `sudo apt install mysql-server` |
| Redis | 6+ (önerilir, zorunlu değil — 2.4'e bakın) | `brew install redis && brew services start redis` | `sudo apt install redis-server` |
| Node.js | `.nvmrc` dosyasındaki sürüm (yalnızca ön yüz derlemesi) | `nvm install` | `nvm install` |
| Git | herhangi | — | — |

**Doğrula:**

```bash
php -v                       # PHP 8.3+
php -m | grep -Ei 'intl|bcmath|gd|pdo_mysql|zip|sodium'   # hepsi listelenmeli
composer -V
mysql --version
redis-cli ping               # PONG (Redis kurduysanız)
node -v                      # nvm use sonrası .nvmrc ile aynı
```

### 2.2 Kodu al ve bağımlılıkları kur

```bash
git clone https://github.com/koneviahmet/magaza-laravel.git magaza
cd magaza
composer install
cp .env.example .env
php artisan key:generate
```

**Doğrula:** `php artisan --version` → `Laravel Framework 13.x`; `.env` içinde `APP_KEY=base64:…` dolu.

### 2.3 Veritabanlarını oluştur

İki veritabanı gerekir: uygulama (`tesbih`) ve testler (`tesbih_test`, `phpunit.xml` bunu kullanır). Parolayı kendiniz belirleyin; **sohbete ya da commit'e yazmayın**.

```bash
mysql -u root -p <<'SQL'
CREATE DATABASE tesbih CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE tesbih_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'tesbih'@'localhost' IDENTIFIED BY 'BURAYA-GUCLU-BIR-PAROLA';
GRANT ALL PRIVILEGES ON tesbih.* TO 'tesbih'@'localhost';
GRANT ALL PRIVILEGES ON tesbih_test.* TO 'tesbih'@'localhost';
FLUSH PRIVILEGES;
SQL
```

Sonra `.env` içinde `DB_PASSWORD=` satırını bu parolayla doldurun (diğer `DB_*` değerleri varsayılan olarak doğru: `127.0.0.1`, `3306`, `tesbih`, `tesbih`).

**Doğrula:** `php artisan db:show` → bağlantı bilgisi ve `Tables 0` (hata yok).

### 2.4 Yerel ortam ayarları (.env)

`.env.example` canlıya yakın güvenli varsayılanlarla gelir. Yerel geliştirme için şunları değiştirin:

```dotenv
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000
ADMIN_REQUIRE_2FA=false     # yalnızca yerelde: panel girişinde 2FA kurulumu istenmez (canlıda her zaman zorunlu)
MAIL_MAILER=log             # e-postalar storage/logs/laravel.log'a yazılır
```

**Redis yoksa** şu üç satırı değiştirin (Redis varsa dokunmayın):

```dotenv
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=database
```

**Doğrula:** `php artisan config:show app.env` → `local`.

### 2.5 Tabloları kur ve demo veriyi yükle

```bash
php artisan migrate --seed
php artisan storage:link
```

`APP_ENV=local` olduğunda seeder şunları da yükler: demo katalog (kategoriler, ürünler, görseller) ve **yalnızca yerel** geliştirici yöneticisi `admin@admin.com` / `admin` (canlı ortamda bu seeder hiçbir şey yapmaz; `store:doctor` canlıda bu hesabı hata sayar).

Kendi yöneticinizi oluşturmak isterseniz: `php artisan store:make-admin`.

**Doğrula:** `php artisan migrate:status | tail -3` → hepsi `Ran`; `php artisan tinker --execute="echo App\Domain\Catalog\Models\Product::count();"` → 0'dan büyük.

### 2.6 Ön yüzü derle

```bash
nvm install        # .nvmrc'deki sürüm
nvm use
npm ci
npm run build
```

**Doğrula:** `ls public/build/manifest.json` var.

### 2.7 Çalıştır

```bash
composer dev
```

Bu komut geliştirme sunucusu (`:8000`), kuyruk işçisi, log izleyici ve Vite'ı birlikte başlatır. Ayrı ayrı çalıştırmak isterseniz: `php artisan serve`, `php artisan queue:work` (ya da `php artisan horizon`), `php artisan schedule:work`, `npm run dev`.

**Doğrula:**

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8000/          # 200
curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8000/yonetim   # 302 (giriş sayfasına)
php artisan store:doctor                                                 # "hata" satırı olmamalı (yerelde uyarılar normal)
```

Tarayıcıda: mağaza `http://localhost:8000`, panel `http://localhost:8000/yonetim`.

### 2.8 Testleri çalıştır

```bash
composer ci     # Pint + Rector (kuru çalışma) + Larastan + Pest + composer audit
```

**Doğrula:** son satırlarda `pest … "passed"` ve hata çıkış kodu yok (`echo $?` → `0`). Yalnızca testler: `composer test` ya da `php artisan test --parallel`.

Tarayıcı testleri (Playwright + axe) yalnızca CI'da çalışır; yerelde istenirse `npm install --no-save @playwright/test@1.49.1 @axe-core/playwright@4.10.1 && npx playwright install chromium` (tarayıcı indirir).

### 2.9 Kurulum tamam — kontrol listesi

- [ ] `http://localhost:8000` açılıyor, ürünler görünüyor
- [ ] `/yonetim` girişi çalışıyor
- [ ] `php artisan store:doctor` → hata yok
- [ ] `composer ci` → yeşil

---

## 3. Canlı sunucuya kurulum

Ayrıntılı ve tek kaynak: **[docs/INSTALL.md](docs/INSTALL.md)**. Özet:

```bash
# 1) Boş Ubuntu 24.04 sunucuyu hazırla (nginx, PHP-FPM, MySQL, Redis, Node, supervisor, cron, ufw, certbot)
sudo bash deploy/provision-ubuntu.sh --domain=ornek.com --site=magaza --dry-run   # önce planı gör
sudo bash deploy/provision-ubuntu.sh --domain=ornek.com --site=magaza

# 2) Kodu al ve derle
composer install --no-dev --optimize-autoloader
npm ci && npm run build

# 3a) İnsan için: web sihirbazı
php artisan store:install-token        # çıktıdaki belirteçle https://ornek.com/kurulum

# 3b) Yapay zekâ / betik için: yapılandırma dosyası (parolalar dosyada değil, ortam değişkeninde)
cp deploy/install.example.json install.json   # düzenleyin; şema: docs/install.schema.json
export DB_PASSWORD='…' INSTALL_ADMIN_PASSWORD='…'
php artisan store:install --config=install.json --dry-run --json
php artisan store:install --config=install.json --json

# 4) Doğrula
php artisan store:doctor
bash deploy/smoke.sh https://ornek.com <panel-yolu>
```

`store:install --json` çıkış kodları: `0` başarılı · `1` bir adım başarısız (hatayı gider, **aynı komutu tekrar** çalıştır; tamamlanan adımlar atlanır) · `2` girdi/bağlantı hatası.

Kurulumdan sonra: zamanlayıcı ve Horizon ([docs/DEPLOY.md](docs/DEPLOY.md)), ödeme anahtarları **panelden** (Ayarlar → Ödeme), yayın öncesi adımlar ([docs/LAUNCH.md](docs/LAUNCH.md)). Birden fazla mağaza aynı sunucuda: [docs/DEPLOY.md](docs/DEPLOY.md) → çoklu site.

---

## 4. Günlük geliştirme

| Komut | İş |
|---|---|
| `composer dev` | Sunucu + kuyruk + log + Vite |
| `composer ci` | Tüm kalite kapıları (her faz sonunda temiz olmalı) |
| `composer lint` / `composer refactor` / `composer analyse` | Pint ile biçimlendir / Rector / Larastan |
| `php artisan test --filter=…` | Tek test |
| `php artisan store:doctor` | Sağlık ve yayın öncesi denetimi |
| `php artisan store:import-products dosya.csv --dry-run` | CSV ile ürün içe aktarma (`store:export-products` ile aynı kolonlar) |
| `php artisan theme:list` · `theme:validate` · `make:theme` | Tema araçları |
| `php artisan plugin:list` · `plugin:enable` · `make:plugin` | Eklenti araçları |
| `php artisan view:clear` | Blade yönergesi/tema değişikliğinden sonra |

**Kod ilkeleri** (ayrıntı: [CLAUDE.md](CLAUDE.md)):

- İş mantığı `app/Domain/*/Actions` içinde; Controller / Livewire / Filament yalnızca Action çağırır.
- Para tamsayı **kuruş** olarak saklanır, `Money` value object ile hesaplanır.
- Her istek FormRequest ile doğrulanır, her kaynak Policy ile korunur.
- Temalar yalnızca sunum içerir (K-085); eklentiler güvenilir koddur (K-092).
- Dokümantasyon Türkçe; kod, sınıf ve değişken adları İngilizce.
- Her geliştirme tarihli olarak `docs/CHANGELOG.md`'nin en üstüne; önemli kararlar `docs/DECISIONS.md`'ye.

---

## 5. Proje yapısı

```
app/
  Domain/{Catalog,Cart,Checkout,Order,Payment,Shipping,Promotion,Customer,Content,Notification,Legal,Plugin,…}/
      Actions/  Models/  Events/  Queries/ …     # iş mantığı
  Filament/                                      # yönetim paneli (yalnızca Action çağırır)
  Http/                                          # mağaza controller'ları, FormRequest'ler, middleware
  Support/{Theme,Hooks,Blocks,Plugins,Install,Packages,…}/   # altyapı
  View/Data/                                     # temaların bağlandığı veri nesneleri (ProductCard, ProductPage…)
themes/{sade,zarif,kehribar}/                    # çekirdek temalar (theme.json, views, blocks, theme.php)
plugins/{whatsapp-destek,webhook}/               # depo içi eklentiler (plugin.json, src/, migrations, views)
resources/blocks/                                # çekirdek blok kütüphanesi
sites/{STORE_CODE}/                              # siteye özel görünüm ezmeleri
deploy/                                          # sunucu hazırlama, dağıtım, nginx/supervisor/cron örnekleri, smoke test
docs/                                            # plan, mimari, kararlar, güvenlik, kurulum, tema, eklenti
tests/Feature, tests/Unit, tests/e2e             # Pest + Playwright
```

---

## 6. Tema ve eklenti sistemi

| | Tema — [docs/THEMES.md](docs/THEMES.md) | Eklenti — [docs/PLUGINS.md](docs/PLUGINS.md) |
|---|---|---|
| Ne için | Görünüm: şablonlar, renk/yazı tipi ayarları, bölgeler, bloklar | Özellik: entegrasyon, olay dinleyici, kendi tabloları, panel sayfaları |
| PHP | Yalnızca `theme.php` → `ThemeContext` (kanca, composer, kısa kod) | Tam yetkili Laravel ServiceProvider |
| Panel | Ayarlar → Temalar / Tema / Bölgeler (canlı önizleme) | Ayarlar → Eklentiler |
| Zip yükleme | `THEMES_ALLOW_UPLOAD=true` + Süper Admin | `PLUGINS_ALLOW_UPLOAD=true` + Süper Admin |

Kanca kataloğu: [docs/HOOKS.md](docs/HOOKS.md). Örnek tema `themes/kehribar`, örnek eklentiler `plugins/whatsapp-destek` ve `plugins/webhook`.

---

## 7. Yapılandırma (.env)

| Anahtar | Açıklama |
|---|---|
| `STORE_CODE` | Sitenin kısa kodu (site ezme klasörü, önbellek öneki) |
| `STORE_THEME` | Varsayılan tema (`themes/{slug}`); panelden değiştirilebilir |
| `STORE_CURRENCY` / `STORE_LOCALES` | Para birimi (ISO 4217) / diller |
| `STORE_ORDER_PREFIX` | Sipariş numarası öneki |
| `ADMIN_PATH` | Yönetim paneli yolu (canlıda tahmin edilmesi zor bir değer) |
| `ADMIN_ALLOWED_IPS` | (isteğe bağlı) panele yalnızca bu IP'lerden erişim |
| `ADMIN_REQUIRE_2FA` | Panel 2FA zorunluluğu (canlıda her zaman açık) |
| `SETTINGS_CACHE_ENABLED` | Panel ayarlarının önbelleği |
| `THEMES_ALLOW_UPLOAD` / `PLUGINS_ALLOW_UPLOAD` | Panelden zip ile kod yükleme (varsayılan kapalı) |
| `PLUGINS_SAFE_MODE` | `true`: hiçbir eklenti yüklenmez (kurtarma) |
| `INSTALL_TOKEN` | (yalnızca kurulumda) web sihirbazı/API belirteci; kurulumdan sonra silin |

Ödeme (iyzico, PayTR), SMTP, SMS, Turnstile anahtarları `.env`'e değil **yönetim panelinden** girilir. Canlı ortam şablonu: [deploy/env.production.example](deploy/env.production.example).

---

## 8. Sorun giderme

| Belirti | Çözüm |
|---|---|
| `SQLSTATE[HY000] [1045] Access denied` | `.env` `DB_*` değerleri; 2.3'teki `GRANT` komutları |
| `Connection refused [tcp://127.0.0.1:6379]` | Redis çalışmıyor: başlatın ya da 2.4'teki Redis'siz ayarları kullanın |
| `Vite manifest not found` | `npm ci && npm run build` (ya da `composer dev` içindeki Vite) |
| Görseller görünmüyor | `php artisan storage:link` |
| Panel girişinde 2FA kurulumu istiyor | Yerelde `ADMIN_REQUIRE_2FA=false`, sonra `php artisan config:clear` |
| Tema/Blade değişikliği yansımıyor | `php artisan view:clear` (önbellek açıksa `php artisan optimize:clear`) |
| Testler `tesbih_test` bulamıyor | 2.3'teki ikinci veritabanı ve yetki |
| `Class "Plugins\…" not found` | Eklenti sınıfları yalnızca eklenti etkinken yüklenir: `php artisan plugin:enable {slug}` |
| Bir eklenti siteyi düşürdü | `.env` → `PLUGINS_SAFE_MODE=true`, `php artisan config:clear`, `php artisan plugin:disable {slug}` |
| PHP eklentisi eksik (`intl`, `bcmath`…) | `php -m` ile kontrol; 2.1'deki paketler |

Daha fazlası: [docs/INSTALL.md](docs/INSTALL.md) → "Sık sorunlar", [docs/RUNBOOK-RESTORE.md](docs/RUNBOOK-RESTORE.md) (yedekten geri dönme).

---

## 9. Yapay zekâ ajanları için kurallar

- **Gizli değerleri** (veritabanı/Redis/SMTP parolaları, yönetici parolası, kurulum belirteci, `APP_KEY`) sohbete, commit'e, `install.json`'a veya log'a yazmayın. `.env` git'e girmez.
- **Ödeme sağlayıcı anahtarlarını girmeyin**; mağaza sahibi panelden girer.
- Canlıda: `--force`, `store:install-token --reopen`, demo veri, `ADMIN_REQUIRE_2FA=false`, `APP_DEBUG=true` **kullanmayın**; `admin@admin.com` geliştirici hesabı canlıda olmamalı.
- Bir adım başarısız olursa hatayı okuyun, nedenini giderin, **aynı komutu** tekrar çalıştırın. Veritabanını silmeyin, `migrate:fresh` çalıştırmayın (yalnızca yerelde ve kullanıcı isterse).
- Belirsizlikte (alan adı, yönetici e-postası, tema, panel yolu) kullanıcıya sorun.
- Kod değiştirecekseniz: [CLAUDE.md](CLAUDE.md) kuralları, değişiklik sonunda `composer ci` yeşil, `docs/CHANGELOG.md` güncel.
- Kurulum bitince kullanıcıya bildirin: mağaza ve panel adresi, `store:doctor` uyarıları, kalan kullanıcı adımları ([docs/LAUNCH.md](docs/LAUNCH.md)).
