# Faz 17 — Çoklu site dağıtımı: uygulama planı

> Üst plan: [../PLAN.md](../PLAN.md) → Faz 17 · Mimari: [../ARCHITECTURE.md](../ARCHITECTURE.md) → "Çoklu site yaklaşımı" · Karar: **K-004** (tek kod tabanı, site başına ayrı kurulum ve veritabanı)
> Durum: ⚪ Bekliyor · Ön koşul: Faz 14 (güvenlik), 15 (performans ayarları), 16 (CI yeşil) tamam.

---

## 1. Amaç ve kapsam

Aynı çekirdek koddan **yeni bir mağaza sitesini dakikalar içinde** kurabilmek ve çekirdeğe gelen her güncellemeyi **tüm sitelere güvenli, sıralı ve kesintisiz** dağıtabilmek. Siteler arası veri, oturum, önbellek, kuyruk ve dosya **tam izole** olmalı.

**Kapsam içi**

| Konu | Çıktı |
|---|---|
| Kurulum | `php artisan store:install` sihirbazı (etkileşimli + etkileşimsiz), `store:doctor`, `store:update` |
| Şablonlar | `stubs/site.env.stub`, sunucu şablonları (nginx, php-fpm havuzu, supervisor/Horizon, cron) |
| Demo veri | Tema önizlemesi için seeder'lar (`DemoCatalogSeeder` vb.) |
| Override | `sites/{code}/` (mevcut `SiteServiceProvider`) + Faz 5 görünüm ezmeleri |
| İzolasyon | Site başına DB kullanıcısı, Linux kullanıcısı, Redis ACL/önek, cookie adı, medya öneki, Horizon öneki |
| Sürümleme | Semver etiketleri, sürüm notları, migration kuralları (expand/contract) |
| Dağıtım | Forge / Ploi / Docker seçenekleri, sıfır kesinti, halka (ring) bazlı yayılım, geri alma |
| Gelecek | `stancl/tenancy` geçiş yolu |

**Kapsam dışı:** tesbih sitesinin içeriği ve canlıya alınması (Faz 18).

---

## 2. Araçlar ve seçenekler

| Araç | Amaç | Gerekçe |
|---|---|---|
| **Laravel Prompts** (framework ile gelir) | Sihirbaz arayüzü | `text`, `select`, `password`, `confirm`, `spin`, `table`; testlerde `expectsQuestion` desteği. |
| Kendi `EnvWriter` sınıfımız | `.env` güvenli yazımı | Değer kaçışlama, satır koruma, yedek alma; paket gerekmez. |
| **Laravel Forge** / **Ploi** | Sunucu sağlama + dağıtım | Her ikisi de site izolasyonu (ayrı Linux kullanıcısı), Let's Encrypt, Horizon daemon, zamanlayıcı, sıfır kesintili dağıtım ve deploy webhook'u sunar. |
| **Docker** (FrankenPHP imajı) + Kamal 2 veya Coolify | Konteyner tabanlı alternatif | Taşınabilir, CI'da imaj bir kez üretilir; Octane kararı (Faz 15) olumluysa doğal uyum. İşletme yükü daha yüksek. |
| **Deployer** (deployer/deployer) | Kendi sunucuna atomik symlink dağıtım | Panel ücreti yok; GitHub Actions'tan tetiklenir. Forge/Ploi istemeyenler için. |
| **laravel/pennant** | Özellik bayrakları | Riskli özellikleri site bazında kademeli açmak. |
| GitHub Actions `deploy.yml` + Environments | Halka bazlı dağıtım orkestrasyonu | Ortam başına onay (manual approval), site başına gizli değişkenler. |

### 2.1 Barındırma seçenekleri karşılaştırması

| Ölçüt | Forge | Ploi | Docker (Kamal/Coolify) | Deployer (yalın VPS) |
|---|---|---|---|---|
| Kurulum kolaylığı | Çok yüksek | Çok yüksek | Orta | Orta |
| Sıfır kesinti | Yerleşik (zero-downtime deployments) | Yerleşik (zero-downtime deployment) | Yerleşik (sağlık kontrollü konteyner değişimi) | Yerleşik (`releases/` + symlink) |
| Site izolasyonu | Ayrı Linux kullanıcısı + FPM havuzu | Aynı | Konteyner başına | Elle |
| Çok site yönetimi | Sunucu başına çok site; API | Aynı; API; daha uygun fiyat | Her site bir servis | Elle / betik |
| Aylık maliyet (panel) | Ücretli | Daha düşük | Coolify ücretsiz (self-host), Kamal ücretsiz | Yok |
| Laravel ekosistemine uyum | Resmî | Güçlü | Genel | Güçlü |
| Önerim | **Başlangıç için 1. tercih** (veya bütçe öncelikliyse Ploi) | Eşdeğer alternatif | 5+ site / Octane / kendi altyapısı | Panel istemeyenler |

---

## 3. `php artisan store:install` sihirbazı tasarımı

### 3.1 İmza

```
php artisan store:install
    {--code=          : Site kodu (a-z0-9-), sites/{code}, önekler}
    {--name=          : Mağaza adı}
    {--url=           : https://alanadi.com}
    {--theme=         : sade|zarif|...}
    {--currency=TRY}
    {--locales=tr     : Virgülle: tr,en}
    {--order-prefix=  : Örn. TSB}
    {--admin-path=    : Varsayılan rastgele öneri: yonetim-xxxx}
    {--admin-name=}
    {--admin-email=}
    {--db-host=} {--db-port=3306} {--db-database=} {--db-username=}
    {--redis-db=      : Paylaşılan Redis'te site için DB numarası}
    {--demo           : Demo veri yükle}
    {--env-only       : Yalnızca .env oluştur, migrate etme}
    {--force          : Kurulu sitede yeniden çalıştır (yalnızca APP_ENV != production)}
```

**Gizli değerler seçenek olarak alınmaz** (kabuk geçmişine düşer): DB şifresi ve admin şifresi yalnızca `password()` istemiyle veya etkileşimsiz modda ortam değişkeninden (`STORE_INSTALL_DB_PASSWORD`) okunur. Admin şifresi etkileşimsiz modda **hiç alınmaz**: kullanıcı rastgele kullanılamaz şifreyle oluşturulur ve 60 dk geçerli **imzalı "şifre belirle" bağlantısı** bir kez ekrana yazılır (log'a yazılmaz).

### 3.2 Akış

```
┌ intro: "Mağaza kurulumu" (çekirdek sürümü: v1.4.0)
│
├ 1. Ön kontroller (spin)                       → başarısızsa açıklamalı çıkış
│    PHP ≥ composer alt sınırı, eklentiler (intl, gd/imagick, bcmath, pdo_mysql, sodium, exif, redis?)
│    storage/ ve bootstrap/cache yazılabilir, vendor/ mevcut, public/build mevcut
│    Kurulu mu? (settings: install.installed_at) → --force yoksa dur
│
├ 2. Site bilgileri
│    code (doğrulama: ^[a-z0-9-]{2,20}$, sites/ altında çakışma uyarısı)
│    name, url (https zorunlu canlıda), theme (select: themes/*/theme.json'dan)
│    currency (select: Currency enum), locales (multiselect), order_prefix (varsayılan code'dan türetilir)
│    admin_path (öneri: "yonetim-" + 4 rastgele karakter)
│
├ 3. Altyapı
│    DB host/port/database/username + password()  → bağlantı testi (spin), utf8mb4 kontrolü
│    Redis host/port/db + password()               → PING + yazma testi; ACL kullanıcısı varsa kullanıcı adı
│    Mail sürücüsü (select: log | smtp | postmark | ses) — ayrıntılar sonradan panelden
│
├ 4. Yönetici
│    admin_name, admin_email (email doğrulama), password() + onay (Password::defaults kuralı)
│
├ 5. Demo veri? (confirm, varsayılan: hayır canlıda / evet yerelde)
│
├ 6. Özet (table) + confirm("Kuruluma başlansın mı?")
│
├ 7. Yürütme (her adım spin + başarı/başarısızlık)
│    a. .env oluştur (stub'tan; mevcutsa .env.backup-YYYYmmddHHMMSS)
│    b. key:generate (yalnızca APP_KEY boşsa)
│    c. config:clear
│    d. migrate --force (settings migration'ları dahil)
│    e. RolesAndPermissionsSeeder
│    f. Ayarları yaz: GeneralSettings, CommerceSettings, (ThemeSettings)
│    g. Süper Admin oluştur + rol ata; "ilk girişte 2FA kur" bayrağı
│    h. storage:link
│    i. sites/{code}/ iskeleti (yoksa): README, lang/tr.json (boş), bootstrap.php (yorum satırları)
│    j. (opsiyonel) DemoSeeder
│    k. optimize (yalnızca production)
│    l. install.installed_at + install.core_version kaydet; activity('install') kaydı
│
├ 8. store:doctor çalıştır → sonuç tablosu
│
└ outro: sonraki adımlar
     - Panel: {url}/{admin_path} — ilk girişte 2FA kurulumu zorunlu
     - Ödeme anahtarlarını panelden girin (Ayarlar → Ödeme) — CLI/.env'e yazılmaz
     - Zamanlayıcı (cron) ve Horizon daemon'ını sunucuda tanımlayın (bkz. docs/DEPLOY.md)
```

Hata yönetimi: 7. adımda bir alt adım başarısız olursa o ana kadar yapılanlar listelenir, `.env` yedeği geri yüklenir (yalnızca 7a'da oluşturulduysa), migration'lar **geri alınmaz** (veri kaybı riski) — kullanıcıya `--force` ile yeniden deneme önerilir. Her alt adım **idempotent** yazılır (var olan rol/kullanıcı/ayar tekrar oluşturulmaz).

### 3.3 Kod yapısı

```
app/Console/Commands/Store/
  InstallCommand.php           # yalnızca istem toplama + adımları sırayla çağırma
  DoctorCommand.php            # store:doctor
  UpdateCommand.php            # store:update (dağıtım kancası)
app/Support/Install/
  InstallContext.php           # readonly DTO: toplanan tüm değerler
  EnvWriter.php                # stub doldurma, kaçışlama, yedek
  Preflight.php                # ön kontroller → list<CheckResult>
  Steps/
    InstallStep.php            # interface: label(): string; run(InstallContext): void; shouldRun(InstallContext): bool
    WriteEnvironment.php
    GenerateKey.php
    RunMigrations.php
    SeedRolesAndPermissions.php
    WriteStoreSettings.php
    CreateSuperAdmin.php       # App\Domain\Customer\... değil, Support\Auth Action'ı çağırır
    LinkStorage.php
    ScaffoldSiteFolder.php
    SeedDemoData.php
    MarkInstalled.php
stubs/
  site.env.stub
  sites/README.stub, sites/bootstrap.stub
database/seeders/Demo/
  DemoSeeder.php, DemoCatalogSeeder.php, DemoContentSeeder.php, DemoOrderSeeder.php
  fixtures/images/             # lisansı uygun örnek görseller
```

`store:doctor` kontrolleri: PHP/eklentiler, `APP_DEBUG=false` (canlı), `APP_KEY`, HTTPS URL, DB/Redis bağlantısı, Redis öneki benzersiz mi, kuyruk çalışıyor mu (Horizon `status`), zamanlayıcı son çalışma (heartbeat cache anahtarı), son yedek yaşı (`backup:list`), bekleyen migration var mı, `storage/` yazılabilir, `public/storage` bağlantısı, ödeme modu (test/canlı), 2FA'sız admin sayısı, çekirdek sürümü. Çıkış kodu: hata varsa 1 (dağıtım sonrası doğrulamada kullanılır).

`store:update` (her dağıtımda): `migrate --force` → `optimize` → `filament:optimize` → `horizon:terminate` → `queue:restart` → `responsecache:clear` (yalnızca tema/görünüm değiştiyse — sürüm notundaki bayrağa göre) → `store:doctor --quiet`.

---

## 4. Site başına `.env` şablonu (`stubs/site.env.stub`)

```dotenv
# ==== {{STORE_NAME}} — store:install tarafından {{DATE}} tarihinde oluşturuldu ====
APP_NAME="{{STORE_NAME}}"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL={{APP_URL}}
APP_LOCALE={{DEFAULT_LOCALE}}
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=tr_TR
APP_TIMEZONE=Europe/Istanbul
APP_MAINTENANCE_DRIVER=cache
APP_MAINTENANCE_STORE=redis

# --- Mağaza ---
STORE_CODE={{STORE_CODE}}
STORE_THEME={{STORE_THEME}}
STORE_CURRENCY={{STORE_CURRENCY}}
STORE_LOCALES={{STORE_LOCALES}}
STORE_ORDER_PREFIX={{ORDER_PREFIX}}
ADMIN_PATH={{ADMIN_PATH}}
HORIZON_PATH={{ADMIN_PATH}}/horizon
SETTINGS_CACHE_ENABLED=true

# --- Log ---
LOG_CHANNEL=stack
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=warning

# --- Veritabanı (site başına ayrı DB + yalnızca bu DB'ye yetkili kullanıcı) ---
DB_CONNECTION=mysql
DB_HOST={{DB_HOST}}
DB_PORT={{DB_PORT}}
DB_DATABASE={{DB_DATABASE}}
DB_USERNAME={{DB_USERNAME}}
DB_PASSWORD={{DB_PASSWORD}}

# --- Redis (paylaşılan sunucuda site başına ACL kullanıcısı + önek + DB) ---
REDIS_CLIENT=phpredis
REDIS_HOST={{REDIS_HOST}}
REDIS_PORT=6379
REDIS_USERNAME={{REDIS_USERNAME}}
REDIS_PASSWORD={{REDIS_PASSWORD}}
REDIS_DB={{REDIS_DB}}
REDIS_CACHE_DB={{REDIS_CACHE_DB}}
REDIS_PREFIX={{STORE_CODE}}_database_
CACHE_STORE=redis
CACHE_PREFIX={{STORE_CODE}}_cache_
QUEUE_CONNECTION=redis
HORIZON_PREFIX={{STORE_CODE}}_horizon:

# --- Oturum ---
SESSION_DRIVER=redis
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_COOKIE={{STORE_CODE}}_session
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
SESSION_DOMAIN=null

# --- Dosyalar / medya ---
FILESYSTEM_DISK=local
MEDIA_DISK=public
MEDIA_CDN_URL=
R2_ACCESS_KEY_ID=
R2_SECRET_ACCESS_KEY=
R2_BUCKET=
R2_ENDPOINT=

# --- E-posta (ayrıntılar panelden de yönetilebilir) ---
MAIL_MAILER={{MAIL_MAILER}}
MAIL_FROM_ADDRESS="siparis@{{DOMAIN}}"
MAIL_FROM_NAME="${APP_NAME}"

# --- Güvenlik (Faz 14) ---
SECURITY_HSTS=true
CSP_REPORT_ONLY=true
CSP_REPORT_URI=
ADMIN_ALLOWED_IPS=
ADMIN_REQUIRE_MFA=true
TURNSTILE_ENABLED=true
TURNSTILE_SITE_KEY=
TURNSTILE_SECRET_KEY=

# --- Yedekleme (Faz 14) ---
BACKUP_DISK=backups
BACKUP_ARCHIVE_PASSWORD=
BACKUP_S3_BUCKET=
BACKUP_S3_ENDPOINT=
BACKUP_S3_KEY=
BACKUP_S3_SECRET=

# --- Hata izleme (Faz 18 kararı) ---
SENTRY_LARAVEL_DSN=
NIGHTWATCH_TOKEN=

# NOT: Ödeme sağlayıcı anahtarları burada DEĞİL — panelde şifreli ayar olarak saklanır.
```

Kurallar: stub'taki her `{{…}}` sihirbazda doldurulur; boş bırakılan gizli değerler (`TURNSTILE_*`, `BACKUP_*`) `store:doctor`'da **uyarı** olarak raporlanır. Yeni çekirdek sürümü yeni bir env anahtarı gerektiriyorsa sürüm notunda belirtilir ve `store:doctor` eksik anahtarı tespit eder (`config/store.php` → `required_env` listesi).

---

## 5. Site izolasyonu (aynı sunucuda birden çok site)

| Katman | İzolasyon |
|---|---|
| İşletim sistemi | Site başına Linux kullanıcısı (Forge/Ploi "isolated site"), ayrı PHP-FPM havuzu, `open_basedir` site köküne |
| Veritabanı | Site başına DB + kullanıcı: `GRANT ALL ON tesbih.* TO 'tesbih'@'localhost'` — başka DB'ye erişim yok |
| Redis | Redis 6+ ACL: `ACL SETUSER tesbih on >*** ~tesbih_* &tesbih_* +@all -@dangerous`; ayrıca önek (`REDIS_PREFIX`, `CACHE_PREFIX`, `HORIZON_PREFIX`) |
| Oturum | Benzersiz `SESSION_COOKIE`, `SESSION_DOMAIN=null` |
| Dosya | Site kökü ayrı; medya kovasında `{STORE_CODE}/` öneki ve site başına kova anahtarı (yalnızca kendi önekine yetkili) |
| Kuyruk | Site başına Horizon daemon (site kullanıcısıyla), kendi Redis öneki |
| Zamanlayıcı | Site başına cron: `* * * * * cd /home/tesbih/current && php artisan schedule:run` |
| Yedek | `backup.name = STORE_CODE`, site başına hedef önek |

---

## 6. Çekirdek güncellemesini sitelere dağıtma stratejisi

### 6.1 Depo ve sürüm modeli

- **Tek çekirdek deposu**, tüm siteler aynı **etiketli sürümü** (`v1.4.0`) çalıştırır; siteler `main`'i değil **etiketi** dağıtır.
- Sürümleme: **semver** — MAJOR (kırıcı: env/şema/tema API'si), MINOR (yeni özellik, geriye uyumlu), PATCH (hata/güvenlik düzeltmesi).
- `config/store.php` → `'core_version' => '1.4.0'` (sürüm etiketleme betiği günceller) — `store:doctor` ve panel alt bilgisinde gösterilir.
- `docs/UPGRADE.md`: her MINOR/MAJOR için yükseltme notları (yeni env anahtarları, elle yapılacak adım, tema uyumluluk notu).
- Siteye özel kod (`sites/{code}/`): 
  - **Seçenek A (öneri, tüm siteler aynı sahibinse):** çekirdek deposunda `sites/` altında; her site yalnızca kendi klasörünü yükler (`SiteServiceProvider` mevcut davranışı).
  - **Seçenek B (siteler farklı müşterilere aitse):** site başına özel "overlay" deposu; dağıtım sırasında `sites/{code}` olarak klonlanır (`git clone --depth 1` dağıtım betiğinde). Böylece bir müşterinin özel kodu diğerine gitmez.

### 6.2 Migration kuralları (sıfır kesinti için zorunlu)

1. **Expand → migrate → contract:** sütun kaldırma/yeniden adlandırma iki sürüme yayılır (önce yeni sütun + çift yazma, sonraki sürümde eskiyi kaldırma).
2. Migration'lar eski kodla uyumlu olmalı (dağıtım anında eski sürüm birkaç saniye yeni şemayla çalışır).
3. Büyük tablolarda `ALTER` → MySQL 8 `ALGORITHM=INSTANT/INPLACE` uygunluğu kontrol edilir; değilse bakım penceresi + sürüm notunda uyarı.
4. Veri dönüşümleri migration içinde değil, kuyruğa atılan tek seferlik job'larda.
5. `DB::prohibitDestructiveCommands()` canlıda açık (mevcut) — `migrate:fresh` imkânsız.
6. CI'da "migration rollback testi": `migrate` → `migrate:rollback --step=N` → `migrate` (Faz 16 testine eklenir).

### 6.3 Halka (ring) bazlı yayılım

```
 etiket v1.4.0 (CI yeşil)
     │
     ▼
 Halka 0: staging.tesbih.com (demo veri + canlı verinin anonimleştirilmiş kopyası)   ← otomatik
     │   smoke test + store:doctor + 24 saat gözlem (PATCH için 1 saat)
     ▼
 Halka 1: kanarya site (ilk dönemde: tesbih.com)                                      ← manuel onay
     │   hata oranı / ödeme başarısı / p95 yanıt izlenir (2–24 saat)
     ▼
 Halka 2: diğer tüm siteler (paralel değil, 2'şerli gruplar)                          ← manuel onay
```

- Güvenlik PATCH'leri için hızlandırılmış yol: Halka 0 → (1 saat) → tüm siteler.
- Riskli özellikler **Pennant** bayrağıyla kapalı gelir, site bazında açılır.

### 6.4 `deploy.yml` (GitHub Actions, orkestrasyon)

```yaml
name: Deploy
on:
  push:
    tags: ['v*.*.*']
  workflow_dispatch:
    inputs:
      ring: { type: choice, options: ['0', '1', '2'], required: true }
      tag: { type: string, required: true }

jobs:
  ci:
    uses: ./.github/workflows/ci.yml          # etiketlenen commit'te CI tekrar yeşil olmalı

  ring-0:
    needs: ci
    environment: staging                       # GitHub Environment: gizli değerler yalnızca burada
    runs-on: ubuntu-24.04
    steps:
      - run: curl -fsS -X POST "${{ secrets.DEPLOY_HOOK_STAGING }}"   # Forge/Ploi deploy webhook
      - run: ./deploy/wait-and-verify.sh "${{ vars.STAGING_URL }}" "${{ github.ref_name }}"

  ring-1:
    needs: ring-0
    environment: production-canary             # "required reviewers" → manuel onay
    steps:
      - run: curl -fsS -X POST "${{ secrets.DEPLOY_HOOK_TESBIH }}"
      - run: ./deploy/wait-and-verify.sh "https://tesbih.com" "${{ github.ref_name }}"

  ring-2:
    needs: ring-1
    environment: production-all                # manuel onay
    strategy:
      max-parallel: 2
      matrix:
        site: ${{ fromJson(vars.RING2_SITES) }} # ["ornek2", "ornek3"] — gizli değil, yalnızca kodlar
    steps:
      - run: curl -fsS -X POST "${{ secrets[format('DEPLOY_HOOK_{0}', matrix.site)] }}"
```

`deploy/wait-and-verify.sh`: `/up` 200 + `/surum` (yalnızca sürüm etiketi döndüren, kimlik doğrulama gerektirmeyen veya IP'ye sınırlı uç nokta) beklenen etiketi döndürene kadar en çok 5 dk bekler; sonra kritik sayfalar 200 (ana sayfa, kategori, ürün, sepet). Başarısızsa iş kırmızı → sonraki halka başlamaz.

### 6.5 Sıfır kesintili dağıtım adımları (Forge/Ploi deploy betiği; Deployer'da aynı sıra)

```bash
# Forge "zero-downtime" yeni sürümü releases/<ts> altına klonlar; aşağıdakiler o dizinde çalışır
$CREATE_RELEASE()                       # Forge makrosu (Ploi'de eşdeğeri)
cd $FORGE_RELEASE_DIRECTORY

git checkout "$DEPLOY_TAG"              # etiket (webhook parametresi veya .deploy-tag dosyası)
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --classmap-authoritative
npm ci --ignore-scripts && npm run build   # veya: CI'da üretilmiş build artefaktını indir (öneri — sunucuda Node gerekmez)

# paylaşılan: .env, storage/ → symlink (Forge otomatik)
php artisan store:update --pre-activate  # migrate --force, optimize, filament:optimize, icons:cache

$ACTIVATE_RELEASE()                     # current → releases/<ts> atomik symlink değişimi

sudo -S service php8.6-fpm reload       # OPcache sıfırlama (validate_timestamps=0)
php artisan store:update --post-activate # horizon:terminate, queue:restart, gerekiyorsa responsecache:clear
php artisan store:doctor --fail-on-error
```

Geri alma: Forge/Ploi "önceki sürüme dön" (symlink geri) + yalnızca **geriye uyumlu** migration'lar olduğu için şema geri alınmaz. Kırıcı migration içeren sürüm MAJOR'dur ve geri alma planı sürüm notunda yazılı olmak zorundadır.

### 6.6 Docker seçeneği (özet)

- CI etiketlerde tek imaj üretir: `ghcr.io/<org>/store-core:v1.4.0` (FrankenPHP tabanı; Octane kararına göre `php-server` veya `octane:frankenphp`).
- İmaj içinde: `vendor` (no-dev), `public/build`, OPcache ayarları; **.env yok**.
- Site = aynı imaj + kendi env dosyası/gizli değerleri + kendi volume'ları (`storage`), ayrı `horizon` ve `scheduler` servisleri.
- Kamal 2: `deploy/kamal/{code}.yml` — sağlık kontrolü `/up` ile kesintisiz konteyner değişimi; migration `kamal app exec --primary "php artisan store:update --pre-activate"`.
- Coolify: aynı imaj, panel üzerinden site başına uygulama.

---

## 7. İleride `stancl/tenancy`'ye geçiş yolu

**Ne zaman?** Site sayısı ~10–15'i aşar ve kurulum/güncelleme işletme yükü baskın hâle gelirse, ya da self-servis (SaaS) mağaza açma hedeflenirse. Bu bir **karar kaydı** gerektirir (K-004'ü değiştirir).

**Bugünden alınan önlemler (borç biriktirmemek için)**

| Önlem | Durum |
|---|---|
| Tüm site değerleri tek noktadan: `Store` sınıfı (`scoped`) | Mevcut |
| Ayarlar DB'de (spatie settings) — tenant DB'sine doğal taşınır | Mevcut |
| Önbellek anahtarları `CacheKeys` + site öneki | Faz 15 |
| Medya yolu `{STORE_CODE}/…` | Faz 15 |
| Statik değişebilir durum yok (arch testi) | Faz 15/16 |
| Kod içinde `config('store.*')` doğrudan okunmaz → `Store` üzerinden (arch testi) | Bu fazda eklenecek |
| Job'lar ve olaylar site bağlamını kendi taşır (serileştirilebilir, global duruma güvenmez) | Bu fazda kural |

**Geçiş adımları (multi-database modu — mevcut "site başına DB" modeline birebir uyar)**

1. Merkezi (central) veritabanı: `tenants` (id = `STORE_CODE`, veri: tema, para birimi, locales, order_prefix…), `domains`.
2. `Store` sınıfı değerlerini `config/store.php` yerine aktif tenant'tan okuyacak şekilde değiştir (tek dosya değişikliği hedefi).
3. Tenancy bootstrapper'ları: Database (tenant DB'si = mevcut site DB'si), Cache (etiket/önek), Filesystem (`{tenant}/` öneki — mevcut medya önekiyle aynı), Queue (job'a tenant id), Redis (önek).
4. Rotalar: mağaza ve panel rotaları `InitializeTenancyByDomain` arkasına; merkezi panel (süper yönetim) ayrı.
5. Komutlar: `tenants:migrate`, `tenants:seed`; `store:install` → `tenant:create` sarmalayıcısı.
6. Horizon: tek Horizon, job başına tenant bağlamı; kuyruk adları tenant'a göre değil, öncelik bazlı.
7. Filament: panel tenant bağlamında (`->tenant()` değil — DB başına tenant olduğu için tenancy middleware'i yeterli).
8. Spatie paketleri: permission önbellek anahtarı tenant'a göre (`PermissionRegistrar::$cacheKey`), medialibrary disk/önek, activitylog tenant DB'sinde.
9. Veri taşıma: mevcut site DB'leri **olduğu gibi** tenant DB'si olur; yalnızca merkezi DB'ye kayıt eklenir → taşıma riski düşük.
10. Eski ayrı kurulumlar ile tenancy kurulumu bir süre birlikte çalışabilir (siteler tek tek taşınır).

> Not: Geçiş sırasında stancl/tenancy'nin güncel kararlı ana sürümü (v3 / v4) ve Laravel 13 uyumu doğrulanacak.

---

## 8. Uygulama adımları

### 17.1 Kurulum altyapısı
- [ ] `stubs/site.env.stub`, `stubs/sites/*` şablonları
- [ ] `EnvWriter` (kaçışlama: boşluk/`#`/`$` içeren değerler tırnaklı; yedek alma; birim testleri)
- [ ] `Preflight` kontrolleri
- [ ] `InstallStep` arayüzü ve 10 adım sınıfı (her biri idempotent)
- [ ] `store:install` komutu (Prompts; etkileşimsiz mod; gizli değerlerin seçenek olarak alınmaması)
- [ ] İmzalı "şifre belirle" bağlantısı (etkileşimsiz mod)
- [ ] `config/store.php`: `core_version`, `required_env`
- [ ] `store:doctor` ve `store:update` komutları

### 17.2 Demo veri
- [ ] `DemoSeeder` ve alt seeder'lar (katalog: 6 kategori × 8 ürün, varyantlar; içerik: sayfalar, menü, banner; örnek siparişler — yalnızca `--demo`)
- [ ] Lisansı uygun fixture görseller; tema önizleme ekran görüntüleri için yeterli çeşitlilik
- [ ] Demo verinin canlıda yanlışlıkla yüklenmesini engelleme (canlıda ek onay)

### 17.3 Override ve izolasyon
- [ ] `sites/{code}/views` → ThemeManager'a bağla (Faz 5 ile)
- [ ] Arch testi: `config('store.')` yalnızca `App\Support\Store` içinde
- [ ] Redis ACL + önek doğrulaması (`store:doctor`: önek başka siteyle çakışıyor mu — `KEYS` değil `SCAN` ile örnek)
- [ ] Sunucu şablonları: nginx (yalnızca `index.php` yürütme, `server_tokens off`, gzip/brotli), php-fpm havuzu, OPcache ayarları (Faz 15), supervisor/Horizon, cron

### 17.4 Sürümleme ve dağıtım
- [ ] `docs/UPGRADE.md`, `docs/DEPLOY.md` (sunucu hazırlama, site ekleme, geri alma)
- [ ] Sürüm etiketleme betiği (`core_version` güncelle + CHANGELOG başlığı + `git tag`)
- [ ] Migration rollback testi (Faz 16 CI'ya)
- [ ] `laravel/pennant` kur; ilk bayrak örneği
- [ ] Forge (veya Ploi) deploy betiği; CI'da üretilen build artefaktının kullanımı
- [ ] `/surum` uç noktası (yalnızca etiket; IP kısıtlı veya token'lı)
- [ ] `deploy.yml` + GitHub Environments (staging, production-canary, production-all) + `deploy/wait-and-verify.sh`
- [ ] Docker seçeneği: `Dockerfile` (FrankenPHP), `compose.yaml` (yerel/tek sunucu), Kamal örnek yapılandırması
- [ ] İkinci deneme sitesi (`ornek2`, tema "sade") ile uçtan uca prova: kurulum → dağıtım → güncelleme → geri alma

### 17.5 Kapanış
- [ ] DECISIONS.md: barındırma seçimi (K-0xx), `sites/` stratejisi (A/B), halka modeli
- [ ] ARCHITECTURE.md (dağıtım diyagramı), README, CHANGELOG, PLAN.md güncelle

---

## 9. Test planı

| Tür | Test |
|---|---|
| Unit | `EnvWriter`: tırnaklama, `$`/`#`/yeni satır içeren değer, mevcut anahtar güncelleme, yedek |
| Unit | `InstallContext` doğrulama (code regex, URL, order_prefix) |
| Feature | `store:install` etkileşimli: tüm sorular (`expectsQuestion`, `expectsConfirmation`, `expectsChoice`) → DB'de ayarlar, Süper Admin, roller, `installed_at` |
| Feature | `store:install --no-interaction` tüm seçeneklerle; şifre seçeneği yok; imzalı bağlantı üretildi |
| Feature | Kurulu sitede ikinci çalıştırma → reddedilir; `--force` canlıda reddedilir |
| Feature | Adım başarısızlığında `.env` yedeği geri yüklenir |
| Feature | `store:doctor` her kontrol için başarılı/başarısız senaryo; çıkış kodu |
| Feature | İki site izolasyonu: aynı Redis'te iki farklı `CACHE_PREFIX`/`SESSION_COOKIE` ile anahtar çakışması yok |
| Arch | `config('store.*')` yalnızca `Store` içinde; job'lar global duruma güvenmez |
| CI | Migration up → rollback → up |
| Uçtan uca (manuel/staging) | `ornek2` kurulumu < 10 dk; v1.0.0 → v1.0.1 dağıtımı sırasında 1 sn aralıklı istek döngüsünde **sıfır 5xx**; geri alma < 2 dk |

---

## 10. Kabul kriterleri

1. Boş bir sunucuda (Forge/Ploi hazırlanmış) yeni site `store:install` ile **≤ 10 dakikada** kurulup panel girişi + 2FA kurulumu yapılabiliyor.
2. Etkileşimsiz kurulum CI'da (staging) betikle çalışıyor; hiçbir gizli değer kabuk geçmişine/loga düşmüyor.
3. Aynı sunucudaki iki site birbirinin DB, Redis anahtarları, oturumu, medyası ve kuyruğuna erişemiyor (test + manuel doğrulama).
4. Etiket → staging → kanarya → diğer siteler akışı onay kapılarıyla çalışıyor; bir halkada doğrulama başarısızsa sonraki başlamıyor.
5. Dağıtım sırasında kesinti yok (sıfır 5xx), geri alma 2 dk içinde.
6. `store:doctor` canlı sitede yeşil; eksik env anahtarlarını ve 2FA'sız adminleri raporluyor.
7. Tenancy geçiş önlemleri arch testleriyle korunuyor; geçiş yolu bu dokümanda ve ARCHITECTURE.md'de yazılı.

---

## 11. Açık sorular

1. **Barındırma:** Forge mu, Ploi mu, Docker (Kamal/Coolify) mu? Sunucu sağlayıcı tercihi (Hetzner, DigitalOcean, yurt içi bir sağlayıcı — KVKK açısından yurt içi veri tutma tercihi var mı)?
2. **Siteler aynı sunucuda mı** olacak, yoksa her site ayrı sunucuda mı (maliyet ↔ izolasyon)?
3. **Sonraki siteler** aynı sahibe mi ait, yoksa farklı müşterilere mi? (`sites/` için Seçenek A veya B belirler.)
4. **Kanarya:** ilk dönemde tek canlı site tesbih olacağı için kanarya = tesbih kabul mü, yoksa staging'de daha uzun gözlem mi?
5. **Bakım penceresi:** kırıcı migration'lar için kabul edilebilir bir zaman aralığı var mı (ör. Pazartesi 04:00–05:00)?
6. **Build konumu:** ön yüz varlıkları CI'da üretilip artefakt olarak mı dağıtılsın (öneri), yoksa sunucuda `npm run build` mı?
7. **SaaS hedefi** var mı? Varsa tenancy geçişini daha erken (5+ sitede) planlamak gerekir.
