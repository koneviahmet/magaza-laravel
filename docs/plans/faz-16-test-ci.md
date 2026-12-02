# Faz 16 — Test, kalite ve CI: uygulama planı

> Üst plan: [../PLAN.md](../PLAN.md) → Faz 16 · Kararlar: K-009 (Node `.nvmrc`), K-010 (testler MySQL'de) → [../DECISIONS.md](../DECISIONS.md)
> Durum: ⚪ Bekliyor · Ön koşul: Faz 0'daki **ilk commit + uzak GitHub deposu** tamamlanmış olmalı (şu an depo yerel, `.github/` yok).

> **Not:** Kalite araçlarının çoğu Faz 1'den beri yerelde çalışıyor (`composer check`). CI iş akışının **iskeleti erken** (uzak depo açılır açılmaz) kurulmalı; bu faz onu tamamlar, sertleştirir ve kapsam/tarayıcı/performans kapılarını ekler. Plan sırası korunsa da 16.1–16.3 adımları Faz 2'den itibaren uygulanabilir.

---

## 1. Amaç ve kapsam

Her değişikliğin, ana dala girmeden önce **otomatik ve tekrarlanabilir** şekilde doğrulanması: biçim, statik analiz, birim/feature/mimari/tarayıcı testleri, bağımlılık güvenliği, performans bütçesi. Yerel komutlar (`composer check`) ile CI **aynı** komutları çalıştırır.

**Kapsam içi:** test stratejisi ve klasör düzeni, Pest (unit/feature/arch/browser), kapsam hedefleri, Larastan seviye yükseltme, Rector/Pint kapıları, GitHub Actions iş akışları, Dependabot, dal koruma kuralları, test verisi (factory/seeder) standartları.
**Kapsam dışı:** dağıtım iş akışı (Faz 17 `deploy.yml`), canlı izleme (Faz 18).

---

## 2. Araçlar ve paketler

| Araç | Durum | Amaç / gerekçe |
|---|---|---|
| **Pest 5** + pest-plugin-laravel | Kurulu | Tüm testler; Laravel yardımcıları. |
| **Pest arch testleri** (yerleşik) | Eklenecek | Mimari kuralları kodla kilitler (Domain → Http bağımlılığı yok, Action'lar `final`, `env()` yalnızca `config/`). |
| **pestphp/pest-plugin-browser** (Playwright) | Eklenecek | Kritik kullanıcı yolları gerçek tarayıcıda. Dusk'a göre: ChromeDriver yönetimi yok, Pest sözdizimi, paralel, Livewire ile sorunsuz. Dusk yalnızca eklenti Laravel 13/Pest 5 ile uyumsuz çıkarsa yedek. |
| **pcov** | CI'da | Kapsam ölçümü; Xdebug'dan çok daha hızlı. |
| Pest `--parallel` (ParaTest) | Eklenecek | MySQL'de test DB'si süreç başına (`tesbih_test_1…`) otomatik. |
| Pest `--mutate` | İsteğe bağlı | Domain çekirdeğinde (Money, VatCalculator, kupon motoru) test kalitesini ölçer; gecelik iş. |
| **Larastan** 3 | Kurulu (seviye 5) | Seviye 6 → 7 → 8 kademeli; gerekirse `phpstan-baseline.neon` yalnızca geçiş için. |
| **Pint** | Kurulu | `--test` kapısı. |
| **Rector** + rector-laravel | Kurulu | CI'da `--dry-run` kapısı (değişiklik önerirse başarısız). |
| `composer audit` / `npm audit` | Eklenecek (CI) | Bilinen açıklar; haftalık zamanlanmış çalışma da (yeni advisory'ler için). |
| **gitleaks** | Eklenecek (CI) | Depoya gizli anahtar sızmasını yakalar (Faz 14 §4.7). |
| **Dependabot** | Eklenecek | composer, npm, github-actions — haftalık, gruplanmış PR'lar. |
| **Lighthouse CI** | Eklenecek | Faz 15 bütçeleri; `main` ve gecelik. |
| shivammathur/setup-php, actions/setup-node | CI | PHP sürüm matrisi; Node `node-version-file: .nvmrc`. |

---

## 3. Test stratejisi

### 3.1 Klasör düzeni

```
tests/
  Unit/                      # Framework'süz saf mantık (DB yok)
    Domain/Shared/           # Money, VatCalculator (mevcut)
    Domain/Promotion/        # Kupon/kampanya kural motoru
    Domain/Shipping/         # Kargo hesaplayıcıları
    Domain/Catalog/          # Stok hesapları, varyant kombinasyonu
  Feature/                   # HTTP, Livewire, Filament, kuyruk, olaylar (RefreshDatabase)
    Checkout/  Payment/  Order/  Customer/  Admin/  Security/  Performance/  Install/
  Arch/                      # Mimari kurallar
  Browser/                   # Pest Browser — kritik yollar
  Load/                      # k6 betikleri (Pest dışı, Faz 15)
  Datasets/                  # Ortak dataset'ler (KDV oranları, kupon senaryoları)
```

`phpunit.xml`'e `Arch` ve `Browser` testsuite'leri eklenir; `Browser` varsayılan çalıştırmada **hariç** (`--testsuite=Browser` ile ayrı iş).

### 3.2 Kapsam matrisi (PLAN.md maddeleri → testler)

| Alan | Birim | Feature | Tarayıcı |
|---|---|---|---|
| Fiyat / KDV / Money | Yuvarlama, para birimi uyuşmazlığı, KDV dahil/hariç, dataset ile tüm oranlar | — | — |
| Kupon / kampanya | Yüzde/sabit/ücretsiz kargo, min. sepet, limit, tarih, birleşebilirlik, öncelik | Kupon uygulama uç noktası + rate limit | Sepette kupon |
| Kargo | Sabit, eşik üstü ücretsiz, desi/ağırlık, bölge | Checkout kargo adımı | — |
| Stok | Rezervasyon, düşüm, iptalde iade, ön sipariş | **Eşzamanlı** son ürün satın alma (iki süreç, `lockForUpdate`) | — |
| Checkout | — | Misafir/üye akışı, adres doğrulama, fiyat yeniden hesaplama, istemci fiyatı yok sayılır | Ürün → sepet → checkout → ödeme (sandbox mock) → onay |
| Ödeme callback | İmza doğrulayıcılar (sağlayıcı test vektörleri) | Geçerli/geçersiz imza, tutar farkı, idempotency, durum geçişi | 3D dönüş sayfası |
| Yetkilendirme | — | Policy'ler, IDOR, rol matrisi (mevcut `RolesTest` genişler), Filament kaynak erişimi | Admin girişi + 2FA |
| Sipariş | Durum makinesi geçişleri | Admin işlemleri, bildirim kuyruğa düşer | — |
| Yasal | — | Sözleşme metni sipariş anında kopyalanır; çerez onayına bağlı script'ler | Çerez bandı |
| Kurulum (Faz 17) | `EnvWriter` | `store:install` etkileşimli/etkileşimsiz | — |
| Tema | — | Her tema her sayfayı 200 ile çizer (dataset: tema × sayfa) | Mobil menü |

### 3.3 Mimari testleri (örnek)

```php
// tests/Arch/ArchitectureTest.php
arch()->preset()->php();
arch()->preset()->security()->ignoring(['App\Domain\Payment\Drivers']); // sağlayıcı imza algoritmaları gerekirse
arch()->preset()->laravel();

arch('domain is framework-light')
    ->expect('App\Domain')
    ->not->toUse(['App\Http', 'App\Livewire', 'App\Filament', 'Illuminate\Http\Request']);

arch('actions are final and invokable or handle()')
    ->expect('App\Domain\*\Actions')
    ->toBeFinal()
    ->toHaveSuffix('Action');

arch('value objects are immutable')
    ->expect('App\Domain\Shared\ValueObjects')
    ->toBeFinal()->toBeReadonly();

arch('no env() outside config')
    ->expect('env')->toOnlyBeUsedIn('config');

arch('no debug helpers')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])->not->toBeUsed();

arch('themes contain no business logic')
    ->expect('Themes')->not->toUse(['App\Domain\*\Actions', 'Illuminate\Support\Facades\DB']);

arch('controllers do not query directly')
    ->expect('App\Http\Controllers')->not->toUse(['Illuminate\Support\Facades\DB']);

arch('models declare fillable')
    ->expect('App\Domain\*\Models')->toHaveProperty('fillable'); // Pest sürümünde destek doğrulanacak; yoksa özel kural
```

### 3.4 Kapsam hedefleri

| Kapsam | Hedef | Uygulama |
|---|---|---|
| `app/Domain` | **≥ %80** satır | Ayrı `phpunit.coverage-domain.xml` (`<source><include>app/Domain</include>`), `pest --coverage --min=80` |
| Tüm `app/` | ≥ %65 (bilgi amaçlı, kapı değil) | Ana kapsam raporu, PR özetine yazılır |
| Kritik sınıflar (Money, VatCalculator, ödeme imza doğrulayıcıları, kupon motoru) | %100 + mutasyon skoru ≥ %85 | Gecelik `pest --mutate --min=85` |

### 3.5 Test verisi standartları

- Her model için factory + anlamlı state'ler (`->outOfStock()`, `->onSale()`, `->paid()`).
- Testlerde gerçek dış servis çağrısı **yok**: `Http::preventStrayRequests()` (`tests/Pest.php` içinde global).
- Zaman: `$this->travelTo()`; para: daima kuruş integer.
- Tarayıcı testleri için `BrowserTestSeeder` (deterministik ürün/kategori; görseller fixture'dan).

---

## 4. GitHub Actions iş akışı tasarımı

### 4.1 İş akışları

| Dosya | Tetikleyici | İşler |
|---|---|---|
| `.github/workflows/ci.yml` | `pull_request`, `push: main` | `lint`, `static`, `tests` (matris), `frontend`, `audit`, `secrets` |
| `.github/workflows/nightly.yml` | `schedule` (her gece 02:00 TRT = 23:00 UTC), `workflow_dispatch` | `browser`, `mutation`, `lighthouse`, `audit` (yeni advisory'ler) |
| `.github/dependabot.yml` | haftalık | composer, npm, github-actions |

### 4.2 `ci.yml`

```yaml
name: CI

on:
  pull_request:
  push:
    branches: [main]

concurrency:
  group: ci-${{ github.workflow }}-${{ github.ref }}
  cancel-in-progress: true

permissions:
  contents: read

env:
  PHP_EXTENSIONS: mbstring, intl, gd, imagick, zip, bcmath, pdo_mysql, sodium, exif, pcntl, redis
  PHP_DEFAULT: '8.6'

jobs:
  lint:
    name: Pint + Rector
    runs-on: ubuntu-24.04
    timeout-minutes: 10
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: ${{ env.PHP_DEFAULT }}
          extensions: ${{ env.PHP_EXTENSIONS }}
          coverage: none
          tools: composer:v2
      - uses: ramsey/composer-install@v3        # composer önbelleği dahil
      - run: vendor/bin/pint --test
      - run: vendor/bin/rector process --dry-run --no-progress-bar

  static:
    name: Larastan
    runs-on: ubuntu-24.04
    timeout-minutes: 15
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with: { php-version: '${{ env.PHP_DEFAULT }}', extensions: '${{ env.PHP_EXTENSIONS }}', coverage: none }
      - uses: ramsey/composer-install@v3
      - uses: actions/cache@v4
        with:
          path: /tmp/phpstan
          key: phpstan-${{ github.sha }}
          restore-keys: phpstan-
      - run: vendor/bin/phpstan analyse --memory-limit=1G --error-format=github --no-progress

  frontend:
    name: Vite build
    runs-on: ubuntu-24.04
    timeout-minutes: 10
    steps:
      - uses: actions/checkout@v4
      - uses: actions/setup-node@v4
        with:
          node-version-file: .nvmrc
          cache: npm
      - run: npm ci --ignore-scripts
      - run: npm run build
      - uses: actions/upload-artifact@v4
        with:
          name: vite-build
          path: public/build
          retention-days: 1

  tests:
    name: Pest (PHP ${{ matrix.php }})
    needs: frontend
    runs-on: ubuntu-24.04
    timeout-minutes: 20
    strategy:
      fail-fast: false
      matrix:
        php: ['8.3', '8.6']        # composer.json alt sınırı + geliştirme/canlı sürümü
        include:
          - php: '8.6'
            coverage: true
    services:
      mysql:
        image: mysql:8.4
        env:
          MYSQL_ROOT_PASSWORD: root
          MYSQL_DATABASE: tesbih_test
        ports: ['3306:3306']
        options: >-
          --health-cmd="mysqladmin ping -h 127.0.0.1 -proot"
          --health-interval=5s --health-timeout=5s --health-retries=20
      redis:
        image: redis:8-alpine
        ports: ['6379:6379']
        options: >-
          --health-cmd="redis-cli ping"
          --health-interval=5s --health-timeout=3s --health-retries=10
    env:
      APP_ENV: testing
      DB_CONNECTION: mysql
      DB_HOST: 127.0.0.1
      DB_PORT: 3306
      DB_USERNAME: root           # paralel testte tesbih_test_N veritabanlarını oluşturabilmesi için
      DB_PASSWORD: root
      REDIS_HOST: 127.0.0.1
      REDIS_CLIENT: phpredis
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: ${{ matrix.php }}
          extensions: ${{ env.PHP_EXTENSIONS }}
          coverage: ${{ matrix.coverage && 'pcov' || 'none' }}
          ini-values: memory_limit=1G
      - uses: ramsey/composer-install@v3
      - uses: actions/download-artifact@v4
        with: { name: vite-build, path: public/build }
      - name: Prepare environment
        run: |
          cp .env.example .env
          php artisan key:generate --ansi
      - name: Unit + Feature + Arch
        if: ${{ !matrix.coverage }}
        run: vendor/bin/pest --parallel --processes=4 --ci
      - name: Tests with domain coverage gate
        if: ${{ matrix.coverage }}
        run: |
          vendor/bin/pest --parallel --processes=4 --ci --coverage --coverage-clover=coverage.xml
          vendor/bin/pest --configuration=phpunit.coverage-domain.xml --coverage --min=80 --ci
      - uses: actions/upload-artifact@v4
        if: ${{ matrix.coverage }}
        with: { name: coverage, path: coverage.xml }

  audit:
    name: Dependency audit
    runs-on: ubuntu-24.04
    timeout-minutes: 10
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with: { php-version: '${{ env.PHP_DEFAULT }}', coverage: none }
      - run: composer audit --locked --no-interaction
      - uses: actions/setup-node@v4
        with: { node-version-file: .nvmrc }
      - run: npm audit --audit-level=high

  secrets:
    name: Secret scan
    runs-on: ubuntu-24.04
    steps:
      - uses: actions/checkout@v4
        with: { fetch-depth: 0 }
      - uses: gitleaks/gitleaks-action@v2
        env:
          GITHUB_TOKEN: ${{ secrets.GITHUB_TOKEN }}
```

Tasarım notları:

- **Ortam değişkenleri:** `phpunit.xml`'deki `<env>` öğeleri `force` olmadığından CI'daki gerçek ortam değişkenlerini ezmez; `DB_DATABASE=tesbih_test` yine `phpunit.xml`'den gelir. Testler `CACHE_STORE=array`, `QUEUE_CONNECTION=sync` kullanır; Redis servisi yalnızca Redis'e özgü davranışı test eden (rate limiter, etiketli cache, Horizon) testler için `->group('redis')` ile kullanılır.
- **Vite manifest:** feature testleri `@vite` içeren view'ları çizer → `frontend` işinin çıktısı indirilir. Alternatif: testlerde `$this->withoutVite()` (daha hızlı, ama tema varlık hatalarını kaçırır).
- **PHP matrisi:** `8.3` (composer alt sınırı) ve `8.6` (geliştirme). Canlı PHP sürümü Faz 17'de netleşince matris ona göre güncellenir; setup-php'nin 8.6'yı desteklediği kurulumda doğrulanır.
- **Güvenlik:** `permissions: contents: read`; üçüncü taraf action'lar kurulum sırasında **commit SHA'ya sabitlenir** (Dependabot günceller); `pull_request_target` kullanılmaz; CI'da hiçbir canlı gizli anahtar yok.
- **Süre hedefi:** PR başına toplam ≤ 8 dk (paralel işler, önbellekler).

### 4.3 `nightly.yml` (özet)

```yaml
on:
  schedule: [{ cron: '0 23 * * *' }]
  workflow_dispatch:
jobs:
  browser:
    # tests ile aynı servisler + php artisan serve arka planda
    steps:
      - ...setup-php, composer, setup-node (.nvmrc), npm ci, npm run build
      - run: npx playwright install --with-deps chromium
      - run: vendor/bin/pest --testsuite=Browser --ci
      - uses: actions/upload-artifact@v4
        if: failure()
        with: { name: browser-screenshots, path: tests/Browser/Screenshots }
  mutation:
    - run: vendor/bin/pest --mutate --min=85 --parallel --everything --covered-only --class='App\Domain\Shared,App\Domain\Promotion'
  lighthouse:
    - run: npx @lhci/cli autorun --config=lighthouserc.json   # demo seed + php artisan serve
  audit:
    - composer audit --locked && npm audit --audit-level=high  # yeni yayımlanan advisory'ler
```

Gecelik başarısızlık → GitHub issue açan adım (`actions/github-script`) veya e-posta bildirimi.

### 4.4 `dependabot.yml`

```yaml
version: 2
updates:
  - package-ecosystem: composer
    directory: /
    schedule: { interval: weekly, day: monday }
    groups:
      laravel: { patterns: ['laravel/*', 'livewire/*', 'filament/*'] }
      spatie: { patterns: ['spatie/*'] }
      dev-tools: { dependency-type: development }
    open-pull-requests-limit: 5
  - package-ecosystem: npm
    directory: /
    schedule: { interval: weekly }
    groups: { frontend: { patterns: ['*'] } }
  - package-ecosystem: github-actions
    directory: /
    schedule: { interval: monthly }
```

### 4.5 Dal koruma (GitHub ayarı — kullanıcı yapar)

- `main` korumalı: PR zorunlu, `lint`, `static`, `tests (8.3)`, `tests (8.6)`, `frontend`, `audit`, `secrets` zorunlu durum kontrolleri.
- Doğrudan push ve force-push kapalı; doğrusal geçmiş (squash merge).
- (Tek geliştirici için) onay sayısı 0 olabilir; ama kontroller zorunlu.

---

## 5. Uygulama adımları

### 16.1 Ön koşul ve iskelet
- [ ] Faz 0: ilk commit ve GitHub uzak deposu (kullanıcı onayıyla)
- [ ] `ci.yml` iskeleti: `lint`, `static`, `tests` (yalnızca 8.6), `frontend` — ilk yeşil çalıştırma
- [ ] `tests/Pest.php`: `Http::preventStrayRequests()` global; ortak expectation'lar (`toRunQueriesAtMost`, `toBeMoney`)

### 16.2 Test altyapısı
- [ ] `phpunit.xml`'e `Arch` ve `Browser` testsuite'leri; `phpunit.coverage-domain.xml`
- [ ] Factory state'leri ve `BrowserTestSeeder`
- [ ] Paralel test (`--parallel`) yerelde MySQL ile doğrula (kullanıcının `CREATE DATABASE` yetkisi veya `tesbih_test_N` önceden oluşturma)
- [ ] `composer check` betiğini CI ile eşitle: `pint --test`, `rector --dry-run`, `phpstan`, `pest --parallel`, `composer audit`

### 16.3 Mimari testleri
- [ ] §3.3'teki arch testleri; mevcut kodda ihlal varsa düzelt (gerekçeli `ignoring` hariç)

### 16.4 Birim ve feature testleri (§3.2 matrisi)
- [ ] Domain birim testleri: Money/KDV (mevcut genişler), kupon, kargo, stok
- [ ] Feature: checkout (misafir/üye), ödeme callback, sipariş durum makinesi, yetkilendirme/IDOR, admin erişimi
- [ ] Eşzamanlılık testi: son stok için iki eşzamanlı sipariş → biri başarısız (iki ayrı DB bağlantısı veya `pcntl_fork`)
- [ ] Tema × sayfa dataset'i (her tema her sayfayı çizer)

### 16.5 Tarayıcı testleri
- [ ] `pestphp/pest-plugin-browser` kur; Playwright Chromium
- [ ] Kritik yollar: (1) ürün arama → ürün → sepete ekle → misafir checkout → mock ödeme → onay; (2) kayıt → giriş → hesabım → sipariş geçmişi; (3) admin giriş + 2FA → ürün oluştur → yayınla; (4) mobil görünümde menü ve sepet çekmecesi; (5) çerez bandı reddet → analitik script yüklenmez
- [ ] Ekran görüntüsü artefaktları ve `nightly.yml` `browser` işi

### 16.6 Statik analiz yükseltmesi
- [ ] Larastan seviye 6 → hataları düzelt (baseline yalnızca geçici, hedef sıfır)
- [ ] Seviye 7, ardından 8 değerlendirmesi (generics, array şekilleri); `phpstan.neon` yorumunu güncelle
- [ ] Rector `--dry-run` CI kapısı

### 16.7 CI tamamlama
- [ ] PHP matrisi (8.3 + 8.6), kapsam kapısı (Domain ≥ %80), `audit`, `secrets` işleri
- [ ] `nightly.yml`: browser, mutation, lighthouse, audit
- [ ] `dependabot.yml`
- [ ] Action'ları SHA'ya sabitle
- [ ] Dal koruma kurallarını kullanıcıya talimat olarak ilet (GitHub ayarı kullanıcıda)
- [ ] README'ye CI rozeti ve "yerelde CI'yı çalıştırma" bölümü
- [ ] DECISIONS.md: **K-0xx — Tarayıcı testleri Pest Browser**; CHANGELOG.md, PLAN.md güncelle

---

## 6. Kabul kriterleri

1. `main`'e açılan her PR'da `ci.yml` çalışıyor, ≤ 8 dk'da bitiyor ve tüm zorunlu kontroller yeşil.
2. `app/Domain` satır kapsamı **≥ %80**; kritik sınıflar %100 ve gecelik mutasyon skoru ≥ %85.
3. Larastan **seviye 6+** sıfır hata (baseline dosyası yok veya boş).
4. Arch testleri mimari ilkeleri (CLAUDE.md) kodla kilitliyor; kasıtlı ihlal içeren bir deneme PR'ı CI'da kırmızı.
5. 5 kritik tarayıcı yolu gecelik işte geçiyor.
6. `composer audit` / `npm audit --audit-level=high` / gitleaks temiz; Dependabot PR'ları açılıyor.
7. Node sürümü yalnızca `.nvmrc`'den okunuyor (iş akışında sabit sürüm yok).
8. Yerelde `composer check` ile CI aynı sonucu veriyor.

---

## 7. Test planı (bu fazın kendisinin doğrulanması)

| Doğrulama | Yöntem |
|---|---|
| CI kapıları gerçekten kırıyor mu? | Deneme dalları: Pint ihlali, Larastan hatası, başarısız test, açıklı bağımlılık (`composer require` eski sürüm), sahte anahtar (`AKIA…`) → her biri kırmızı |
| Kapsam kapısı | Domain'den bir testi kaldır → `--min=80` başarısız |
| Paralel testler izole mi? | `--parallel` ile 3 ardışık çalıştırma, aynı sonuç; rastgele sıra (`--order-by=random`) |
| Tarayıcı testleri kararlı mı? | 10 ardışık gecelik çalıştırmada ≤ 1 dengesiz (flaky) başarısızlık; dengesizler `->skipOnCi()` değil düzeltilir |
| Matris | 8.3 ve 8.6'da aynı sonuç |

---

## 8. Açık sorular

1. **GitHub deposu:** özel (private) depo mu? GitHub Actions dakika kotası (özel depoda ücretsiz katman 2 000 dk/ay) yeterli mi, yoksa self-hosted runner mı?
2. **Canlı PHP sürümü:** sunucuda 8.6 mı kullanılacak? (Matrisi ve `composer.json` `php` alt sınırını buna göre daraltabiliriz.)
3. **Larastan hedefi:** seviye 6'da mı duralım, yoksa 8'e mi çıkalım (daha fazla tip açıklaması işi)?
4. **Kapsam raporu servisi:** Codecov gibi harici bir servis istenir mi, yoksa yalnızca GitHub artefaktı yeterli mi? (Harici servis = kod meta verisinin üçüncü tarafa gitmesi.)
5. **PR onayı:** tek geliştirici akışında zorunlu onay sayısı 0 mı kalsın?
