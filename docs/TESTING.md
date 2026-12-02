# Test, kalite ve CI

Ayrıntılı plan: [plans/faz-16-test-ci.md](plans/faz-16-test-ci.md)

## Komutlar

| Komut | Ne yapar |
|---|---|
| `composer check` | Pint (biçim) + Larastan + Pest — her değişiklikten sonra |
| `composer ci` | CI'ın yerel karşılığı: Pint `--test` + Rector `--dry-run` + Larastan + Pest + `composer audit` |
| `composer test` | Yalnızca Pest |
| `composer test:parallel` | Pest paralel (veritabanı kullanıcısı `CREATE/DROP` yetkisi ister — aşağıya bakın) |
| `composer refactor` | Rector değişikliklerini uygular (sonra `composer check`) |

Testler MySQL'de çalışır (`tesbih_test`, K-010). Yerelde paralel çalıştırma için test kullanıcısına yetki:
`GRANT ALL ON \`tesbih_test%\`.* TO 'tesbih'@'localhost';` (her süreç `tesbih_test_test_N` veritabanı açar). CI'da MySQL root ile paralel çalışır.

## Test düzeni

```
tests/
  Unit/
    Architecture/   # Pest arch: katmanlar, güvenlik, değişmezlik kuralları
    Domain/         # Money, KDV, T.C./VKN, slug — framework'süz
    Promotion/      # Kampanya motoru (saf; 25 rastgele sepette değişmezler)
  Feature/          # HTTP, panel (Livewire), olaylar, kuyruk — RefreshDatabase
    Admin  Catalog  Checkout  Content  Customer  Legal  Notification
    Order  Performance  Promotion  Security  Shipping  Store  Theme
```

### Kurallar

- **Dış servis yok:** `Tests\TestCase` her testte `Http::preventStrayRequests()` çağırır; ödeme, SMS, Turnstile çağrıları `Http::fake()` ile taklit edilir.
- **N+1:** `Model::shouldBeStrict()` testlerde açık; döngüdeki açık sorgular için `countQueries()` + `Performance/QueryBudgetTest`.
- **Para:** daima kuruş tamsayı; zaman `travel()`/`travelTo()`.
- **Mimari kurallar** (`tests/Unit/Architecture`): alan katmanı HTTP/panel katmanına bağımlı değil; mağaza/hesap/ödeme denetleyicileri `DB` kullanmaz; Action'lar `final`; değer nesneleri `final readonly`; `env()` yalnızca `config/`; `dd`/`dump`/`eval`/`exec`/`unserialize` yok; kampanya motoru saf.
- **Statik analiz:** Larastan seviye 7 (19.13). Panelde oturumdaki personel için `App\Filament\Support\Admin::user()` (tipli `User`), tipli kodda cümle çevirisi için `__s()` (her zaman metin) kullanılır. spatie/laravel-settings özellik belgesini çözümlediği için ayar sınıflarında ayrıntılı dizi tipleri `@phpstan-var` ile verilir (`@var` değil).

## CI (GitHub Actions)

| İş akışı | Tetikleyici | İşler |
|---|---|---|
| `.github/workflows/ci.yml` | PR, `main`'e push | **Biçim ve Rector** · **Larastan** · **Testler** (PHP 8.5 ve 8.6, MySQL 8.4, paralel; 8.6'da pcov kapsam raporu → iş özeti + `coverage.xml` artefaktı + **`app/Domain` kapsam kapısı %80**: `.github/scripts/coverage-gate.php`, eşik depo değişkeni `DOMAIN_COVERAGE_MIN` ile değişir) · **Ön yüz derlemesi** · **Bağımlılık güvenliği** (`composer audit`, `npm audit`) · **Gizli anahtar taraması** (gitleaks) |
| `.github/workflows/nightly.yml` | Her gece 02:00 TRT, elle | Yeni güvenlik uyarıları · **Lighthouse** (mobil; ana sayfa, kategori, sepet; `lighthouserc.json` bütçesi: erişilebilirlik/en iyi uygulamalar ≥ 0,9 ve CLS < 0,1 kapı, performans ve LCP uyarı) |
| `.github/dependabot.yml` | Haftalık/aylık | composer (Laravel/Filament grubu), npm, GitHub Actions |

**Depoyu GitHub'a gönderince:** `main` için dal koruması — PR zorunlu, `Biçim ve Rector`, `Larastan`, `Testler (PHP 8.6)`, `Ön yüz derlemesi`, `Bağımlılık güvenliği`, `Gizli anahtar taraması` zorunlu kontroller.

### Kapsam

Yerelde kapsam sürücüsü (pcov/Xdebug) kurulu değil; kapsam CI'da ölçülür. Hedef: `app/Domain` ≥ %80. İlk CI ölçümünden sonra eşik kapıya çevrilir (`--coverage --min=…`, ACIK-KARARLAR).

## Ertelenenler

- **Tarayıcı testleri** (Pest Browser / Playwright): Playwright tarayıcı ikili dosyalarının indirilmesi gerekiyor; kritik yollar şimdilik HTTP düzeyindeki uçtan uca testler ve her fazdaki elle tarayıcı denemeleriyle kapsanıyor (K-079).
- **Mutasyon testi** (`pest --mutate`): Money, KDV, kampanya motoru için gecelik iş olarak eklenecek.
- **Larastan seviye 7+** (seviye 7'de ~108 bulgu).

## Tarayıcı testleri (Faz 19.14)

- `tests/e2e/*.spec.ts` — Playwright (masaüstü Chrome + Pixel 7): misafir havale siparişi uçtan uca, ürün galerisi, müşteri girişi, panel giriş sayfası, gizli yollar; `a11y.spec.ts` 8 sayfada axe-core (WCAG 2.1 AA) — **critical/serious ihlal sıfır** kapısı, diğerleri rapora eklenir.
- **Yalnızca CI'da kurulur ve çalışır** (`ci.yml` → `e2e`): `npm install --no-save @playwright/test@1.49.1 @axe-core/playwright@4.10.1` + `npx playwright install --with-deps chromium`; paketler `package-lock.json`'a girmez, yerel makineye tarayıcı indirilmez. Demo katalog `APP_ENV=local` ile yüklenir; başarısızlıkta `playwright-report` artefaktı.
- Seçiciler yerel tarayıcıda elle doğrulandı (sipariş TSB-…, havale). İlk CI çalışması axe bulgularını ilk kez ölçecek; çıkan erişilebilirlik sorunları ayrı iş olarak düzeltilir.

