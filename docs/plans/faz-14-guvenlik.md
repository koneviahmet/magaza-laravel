# Faz 14 — Güvenlik sertleştirme: uygulama planı

> Üst plan: [../PLAN.md](../PLAN.md) → Faz 14 · İlkeler: [../SECURITY.md](../SECURITY.md) · Kararlar: [../DECISIONS.md](../DECISIONS.md)
> Durum: ⚪ Bekliyor · Ön koşul: Faz 3 (Filament), 6 (checkout), 7 (ödeme), 9 (Fortify), 11 (formlar) en az iskelet olarak hazır.

---

## 1. Amaç ve kapsam

Uygulamanın tüm yüzeyini (mağaza önyüzü, Filament paneli, ödeme callback'leri, dosya yükleme, kuyruk/Horizon, yedekler) **varsayılan olarak güvenli** hâle getirmek ve bu güvenliği **testlerle kilitlemek**. SECURITY.md'deki kurallar bu fazda koda dönüşür. Bundan sonraki her faz yeni bir uç nokta eklediğinde bu fazda kurulan mekanizmaları (limiter, policy, CSP preset'i, Turnstile kuralı) kullanır.

**Kapsam içi**

| Alan | Sonuç |
|---|---|
| HTTP güvenlik başlıkları | CSP (nonce tabanlı), HSTS, X-Frame-Options/`frame-ancestors`, Referrer-Policy, Permissions-Policy, X-Content-Type-Options, COOP |
| Kötüye kullanım koruması | Rate limiting (adlandırılmış limiter'lar), Cloudflare Turnstile, Cloudflare WAF kuralları |
| Kimlik ve yetki | Admin 2FA zorunlu, admin IP kısıtlama, Policy kapsama denetimi (IDOR), oturum sertleştirme |
| Girdi/çıktı | FormRequest kapsama denetimi, HTML temizleme (zengin metin), dosya yükleme güvenliği |
| Ödeme | Callback imza + tutar + idempotency, CSRF istisnası yalnızca imzalı rotalarda |
| Gizli anahtarlar | `.env` politikası, ödeme anahtarlarının şifreli ayarda saklanması, anahtar rotasyonu |
| Yedekleme | `spatie/laravel-backup`: şifreli, uzak depoya, izlenen, geri yükleme prosedürü |
| Denetim | Güvenlik olaylarının aktivite kaydı, log'da kişisel veri maskeleme |
| Süreç | Bağımlılık taraması (Faz 16 CI'ya bağlanır), her faz sonunda güvenlik incelemesi |

**Kapsam dışı:** CI iş akışının kendisi (Faz 16), sunucu/OS sertleştirme ayrıntıları ve DNS/SSL (Faz 17–18), hata izleme servisi seçimi (Faz 18).

---

## 2. Araçlar ve paketler

| Araç | Amaç | Gerekçe / alternatif |
|---|---|---|
| **spatie/laravel-csp** (v3) | CSP başlığı, nonce üretimi, preset'ler, report-only modu | Laravel'e yerel, nonce'u Vite ve Livewire'a bağlamak kolay; preset sınıfları test edilebilir. Alternatif `bepsvpt/secure-headers` tüm başlıkları yapar ama CSP preset'leri daha hantal. |
| Kendi `SecurityHeaders` middleware'i | CSP dışındaki statik başlıklar | 30 satırlık kod için paket gereksiz; değerler `config/security.php`'den okunur, site bazında değişebilir. |
| **Cloudflare Turnstile** | Bot koruması (kayıt, iletişim, yorum, bülten, şifre sıfırlama) | Ücretsiz, görünmez/yönetilen mod, reCAPTCHA'nın aksine Google'a çerez/izleme göndermez → KVKK çerez bandını şişirmez. Paket yerine **kendi `Turnstile` doğrulama kuralımız** (tek HTTP çağrısı; bağımlılık yok). İstenirse `ryangjchandler/laravel-cloudflare-turnstile` ile değiştirilebilir. |
| **monicahq/laravel-cloudflare** | Cloudflare IP aralıklarını güvenilir proxy olarak tanıma | Olmazsa `request()->ip()` Cloudflare IP'si olur → rate limiting ve admin IP kısıtlaması çalışmaz. IP listesini zamanlanmış komutla günceller. |
| **stevebauman/purify** (HTML Purifier) | Zengin metin (ürün açıklaması, blog) temizleme | `{!! !!}` yalnızca temizlenmiş alanda kullanılabilir; Eloquent cast'i (`PurifyHtmlOnGet`/`OnSet`) var. Alternatif `mews/purifier`. |
| **spatie/laravel-backup** (v9+) | Veritabanı + medya yedeği, şifreleme, temizlik, sağlık izleme | Laravel ekosisteminde standart; zip şifreleme (AES-256), çoklu hedef disk, `backup:monitor` bildirimleri. |
| **Filament MFA** (Filament 4 yerleşik) | Admin 2FA (TOTP + kurtarma kodları) | Ek paket gerekmez; `->multiFactorAuthentication(..., isRequired: true)`. Filament sürümü Faz 3'te netleşir; v3 kalırsa `stephenjude/filament-two-factor-authentication`. |
| **Fortify 2FA** | Müşteri hesabında isteğe bağlı 2FA | Faz 9'da Fortify zaten var; burada yalnızca açılır. |
| **roave/security-advisories** (dev) | Bilinen açıklı sürümün `composer require` ile kurulmasını engeller | Sıfır çalışma maliyeti; `composer audit`'i tamamlar. |
| `composer audit`, `npm audit` | Bağımlılık açıkları | Faz 16 CI işine bağlanır; yerelde `composer check`'e eklenir. |
| Pest arch `security` preset'i | `eval`, `exec`, `md5`, `unserialize` vb. yasaklı fonksiyon kontrolü | Faz 16'da genişletilir; bu fazda temel kural eklenir. |
| `/security-review` skill'i | Her faz sonu güvenlik incelemesi | CLAUDE.md kuralı; bulgular bu dosyanın sonundaki tabloya işlenir. |

> **Değerlendirilip alınmayanlar:** Enlightn (bakımı yavaşladı, Laravel 13 desteği belirsiz), reCAPTCHA (KVKK/çerez yükü), Google'a bağlı hCaptcha (ücretsiz katman reklam/veri politikası).

---

## 3. Yapılandırma örnekleri

### 3.1 `config/security.php` (yeni)

```php
return [
    'headers' => [
        'hsts' => [
            'enabled' => env('SECURITY_HSTS', app()->isProduction()),
            'max_age' => 31536000,          // 1 yıl; ilk hafta 300 ile başla
            'include_subdomains' => true,
            'preload' => false,             // Faz 18 + 1 ay stabil çalıştıktan sonra
        ],
        'referrer_policy' => 'strict-origin-when-cross-origin',
        'permissions_policy' => 'camera=(), microphone=(), geolocation=(), payment=(self), usb=()',
        'frame_options' => 'SAMEORIGIN',    // ödeme iFrame'i bizim sayfamızda; biz başka yerde iframe'lenmeyiz
    ],

    'csp' => [
        'report_only' => env('CSP_REPORT_ONLY', true), // önce 2 hafta report-only
        'report_uri' => env('CSP_REPORT_URI'),          // /csp-report veya hata izleme servisi
    ],

    'admin' => [
        'allowed_ips' => array_filter(explode(',', (string) env('ADMIN_ALLOWED_IPS', ''))), // boş = kısıtlama yok
        'require_mfa' => env('ADMIN_REQUIRE_MFA', true),
    ],

    'turnstile' => [
        'enabled' => env('TURNSTILE_ENABLED', false),
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],
];
```

`.env.example` eklemeleri (değerler boş):

```dotenv
# --- Güvenlik ---
SECURITY_HSTS=false
CSP_REPORT_ONLY=true
CSP_REPORT_URI=
ADMIN_ALLOWED_IPS=
ADMIN_REQUIRE_MFA=true
TURNSTILE_ENABLED=false
TURNSTILE_SITE_KEY=
TURNSTILE_SECRET_KEY=
SESSION_SECURE_COOKIE=true
BACKUP_ARCHIVE_PASSWORD=
BACKUP_DISK=backups
```

### 3.2 CSP preset'leri (spatie/laravel-csp v3)

Mağaza ve panel için **ayrı** politika: Filament/Alpine panelde `unsafe-eval` gerektirebilir; mağazada gerektirmemeli.

```php
// app/Support/Security/Csp/StorefrontPreset.php
final class StorefrontPreset implements Preset
{
    public function configure(Policy $policy): void
    {
        $policy
            ->add(Directive::DEFAULT, Keyword::SELF)
            ->add(Directive::BASE, Keyword::SELF)
            ->add(Directive::OBJECT, Keyword::NONE)
            ->add(Directive::FORM_ACTION, [Keyword::SELF, ...PaymentHosts::formActions()])
            ->add(Directive::FRAME_ANCESTORS, Keyword::SELF)
            ->add(Directive::SCRIPT, [Keyword::SELF, Keyword::STRICT_DYNAMIC, 'https://challenges.cloudflare.com'])
            ->addNonce(Directive::SCRIPT)
            ->add(Directive::STYLE, [Keyword::SELF])
            ->addNonce(Directive::STYLE)
            ->add(Directive::IMG, [Keyword::SELF, 'data:', config('media-library.cdn_host')])
            ->add(Directive::FONT, [Keyword::SELF])
            ->add(Directive::CONNECT, [Keyword::SELF])
            ->add(Directive::FRAME, ['https://challenges.cloudflare.com', ...PaymentHosts::frames()])
            ->add(Directive::UPGRADE_INSECURE_REQUESTS, Value::NO_VALUE);
    }
}
```

- `PaymentHosts` sınıfı aktif ödeme driver'larından host listesini toplar (iyzico, PayTR iFrame host'ları) — yeni driver kendi host'unu bildirir, CSP elle düzenlenmez.
- Analitik/pazarlama host'ları (GA4, GTM, Meta Pixel) **yalnızca çerez onayı verildiyse** ekleyen ayrı bir `MarketingPreset` (Faz 11/13 ile uyumlu).
- Nonce bağlama (AppServiceProvider):

```php
Vite::useCspNonce(app('csp-nonce'));
```

- Livewire: `config/livewire.php` → `'csp_safe' => true` (Alpine CSP derlemesi). Tema şablonlarında `x-data="{ open: false }"` gibi satır içi ifadeler yerine `Alpine.data('menu', ...)` bileşenleri kullanılır — **Faz 5 tema kuralı olarak THEMES.md'ye eklenecek.**
- Filament paneli: `AdminPreset` (`unsafe-eval` gerekiyorsa yalnızca panelde), panel middleware yığınına eklenir.
- Rapor: `POST /csp-report` (CSRF muaf, `throttle:csp-report`, gövde boyutu 8 KB sınırı), raporlar günlük log kanalına örnekleme ile yazılır.

### 3.3 `SecurityHeaders` middleware'i

```php
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;

        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', config('security.headers.frame_options'));
        $h->set('Referrer-Policy', config('security.headers.referrer_policy'));
        $h->set('Permissions-Policy', config('security.headers.permissions_policy'));
        $h->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups'); // 3D Secure açılır pencereleri için
        $h->remove('X-Powered-By');

        if ($request->isSecure() && config('security.headers.hsts.enabled')) {
            $h->set('Strict-Transport-Security', $this->hsts());
        }

        return $response;
    }
}
```

`bootstrap/app.php`:

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->trustProxies(at: LaravelCloudflare::getProxies()); // monicahq/laravel-cloudflare
    $middleware->web(append: [SecurityHeaders::class, AddCspHeaders::class]);
    $middleware->validateCsrfTokens(except: ['odeme/bildirim/*', 'csp-report']);
    $middleware->alias(['admin.ip' => RestrictAdminIp::class]);
})
```

Sunucu tarafı: `expose_php = Off` (php.ini), nginx `server_tokens off;` — Faz 17 sunucu şablonuna yazılır.

### 3.4 Rate limiting (adlandırılmış limiter'lar)

`app/Providers/AppServiceProvider.php` → ayrı `RateLimitServiceProvider` (okunabilirlik için):

```php
RateLimiter::for('login', fn (Request $r) => [
    Limit::perMinute(5)->by(Str::lower((string) $r->input('email')).'|'.$r->ip()),
    Limit::perMinute(20)->by($r->ip()),                   // e-posta değiştirerek deneme
]);
RateLimiter::for('register', fn (Request $r) => Limit::perMinute(3)->by($r->ip()));
RateLimiter::for('password-reset', fn (Request $r) => Limit::perMinute(3)->by($r->ip()));
RateLimiter::for('coupon', fn (Request $r) => Limit::perMinute(10)->by($r->session()->getId()));
RateLimiter::for('checkout', fn (Request $r) => Limit::perMinute(10)->by($r->user()?->id ?: $r->session()->getId()));
RateLimiter::for('search', fn (Request $r) => Limit::perMinute(60)->by($r->ip()));
RateLimiter::for('contact', fn (Request $r) => Limit::perHour(5)->by($r->ip()));
RateLimiter::for('payment-callback', fn (Request $r) => Limit::perMinute(120)->by($r->ip()));
RateLimiter::for('admin-login', fn (Request $r) => Limit::perMinute(5)->by($r->ip())->response(
    fn () => abort(429)));
```

- Fortify: `config/fortify.php` → `'limiters' => ['login' => 'login', 'two-factor' => 'two-factor']`.
- Livewire aksiyonları (kupon uygula, sepete ekle) HTTP rotası olmadığı için **Action içinde** `RateLimiter::attempt()` ile korunur; ortak `EnforcesRateLimit` trait'i.
- Limiter deposu Redis (`CACHE_STORE=redis`); çoklu sitede anahtar öneki site koduna göre ayrılır (Faz 17).
- Kupon brute-force: 10 başarısız denemeden sonra oturum 15 dk kupon girişinden men + aktivite kaydı.

### 3.5 Cloudflare Turnstile kuralı

```php
final class Turnstile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! config('security.turnstile.enabled')) {
            return; // yerel/test ortamı
        }

        $ok = Http::asForm()->timeout(5)->retry(1, 200)
            ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('security.turnstile.secret_key'),
                'response' => $value,
                'remoteip' => request()->ip(),
            ])->json('success') === true;

        if (! $ok) {
            $fail(__('Güvenlik doğrulaması başarısız. Lütfen tekrar deneyin.'));
        }
    }
}
```

- Kullanım: `'cf-turnstile-response' => ['required_if_accepted:...', new Turnstile]` → kayıt, iletişim, yorum, bülten, şifre sıfırlama FormRequest'leri.
- Tema tarafı: `<x-turnstile />` Blade bileşeni (çekirdekte, temalar yalnızca yerleşimini seçer).
- Cloudflare erişilemezse: **fail-closed** (form reddedilir) varsayılan; açık soru §9.
- Test anahtarları: Cloudflare'in yayımladığı her zaman geçen/kalan test site key'leri `phpunit.xml`'de değil, `Http::fake()` ile kullanılır.

### 3.6 Admin: 2FA zorunlu + IP kısıtlama

```php
// app/Providers/Filament/AdminPanelProvider.php
->path(config('store.admin_path'))
->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: config('security.admin.require_mfa'))
->middleware([..., 'admin.ip'])
->authMiddleware([Authenticate::class])
```

```php
final class RestrictAdminIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = config('security.admin.allowed_ips');

        if ($allowed !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowed)) {
            abort(404); // 403 yerine 404: panelin varlığını sızdırma
        }

        return $next($request);
    }
}
```

- Aynı middleware Horizon rotasına da uygulanır (`config/horizon.php` → `'middleware' => ['web', 'admin.ip']`).
- Admin girişinde: başarısız giriş → `activity('security')`; 5 başarısız denemede Süper Admin'e bildirim (Faz 12 kanalı).
- Admin oturum ömrü kısaltılır (panel için ayrı `SESSION_LIFETIME` yok → panel middleware'inde 30 dk hareketsizlikte çıkış).

### 3.7 Oturum ve çerezler

| Ayar | Değer |
|---|---|
| `SESSION_SECURE_COOKIE` | `true` (canlı) |
| `SESSION_SAME_SITE` | `lax` (3D Secure dönüşü POST olduğundan `strict` callback'i kırar) |
| `SESSION_ENCRYPT` | `true` (mevcut) |
| `SESSION_COOKIE` | site koduna göre benzersiz (`tesbih_session`) — Faz 17 şablonu |
| Giriş/çıkış | `session()->regenerate()` / `invalidate()` (Fortify varsayılanı, testle doğrulanır) |
| Yetki değişimi | Rol değişince kullanıcının diğer oturumları kapatılır (`Auth::logoutOtherDevices` muadili) |

### 3.8 Dosya yükleme

```php
// Ortak kural seti: App\Support\Security\Rules\SafeImage
['required', File::image()->types(['jpg', 'jpeg', 'png', 'webp', 'avif'])->max(8 * 1024)->dimensions(Rule::dimensions()->maxWidth(6000)->maxHeight(6000))]
```

- SVG kapalı (`allowSvg` yok); ileride gerekirse `enshrined/svg-sanitize` ile.
- Orijinaller `media-private` diskinde (web kökü dışında); yalnızca dönüştürülmüş (yeniden kodlanmış → EXIF/payload temizlenmiş) türevler public/CDN diskine.
- Dosya adı her zaman üretilir (`Str::uuid()`), kullanıcı adı kullanılmaz.
- Fatura/PDF/KVKK veri indirme: `URL::temporarySignedRoute(..., now()->addMinutes(15))` + Policy.
- `public/` altında PHP yürütme yalnızca `index.php` (nginx kuralı, Faz 17).

### 3.9 Ödeme callback'leri

Her driver `PaymentGateway::verifyCallback(Request): CallbackResult` uygular; ortak akış `HandlePaymentCallbackAction` içinde:

1. **İmza:** sağlayıcının HMAC'i `hash_equals()` ile karşılaştırılır (zamanlama saldırısına karşı).
2. **Eşleşme:** `merchant_oid`/`conversationId` → `Payment` kaydı; yoksa 404 + log.
3. **Tutar ve para birimi:** callback tutarı == `Payment::amount` (kuruş) ve aynı para birimi; değilse `PaymentAmountMismatch` olayı + sipariş askıya.
4. **Idempotency:** `payment_transactions` üzerinde `unique(gateway, external_id)`; `DB::transaction` + `lockForUpdate()`; tekrar gelen callback mevcut sonucu döner.
5. **Durum geçişi:** yalnızca izinli geçiş (Faz 8 durum makinesi).
6. **Yanıt:** sağlayıcının beklediği gövde (PayTR: `OK`), hata ayrıntısı dışarı verilmez.
7. **Log:** ham gövde maskeleme sonrası (`card*`, `cvc`, `token`, `hash` alanları çıkarılır).

Ödeme anahtarları `PaymentSettings` içinde spatie settings **`encrypted()`** ile saklanır; panelde yalnızca "ayarlı / ayarlı değil" ve son 4 karakter gösterilir.

### 3.10 Yedekleme (`config/backup.php` özeti)

```php
'backup' => [
    'name' => env('STORE_CODE'),
    'source' => [
        'files' => [
            'include' => [storage_path('app/private'), storage_path('app/public')], // medya (CDN'de değilse)
            'exclude' => [storage_path('app/backup-temp'), storage_path('framework')],
        ],
        'databases' => ['mysql'],
    ],
    'database_dump_compressor' => GzipCompressor::class,
    'destination' => ['disks' => [env('BACKUP_DISK', 'backups')]], // R2/S3/Backblaze, ayrı hesap/anahtar
    'password' => env('BACKUP_ARCHIVE_PASSWORD'),
    'encryption' => 'default', // AES-256
],
'monitor_backups' => [[
    'name' => env('STORE_CODE'),
    'disks' => [env('BACKUP_DISK', 'backups')],
    'health_checks' => [MaximumAgeInDays::class => 1, MaximumStorageInMegabytes::class => 20000],
]],
'cleanup' => ['default_strategy' => ['keep_all_backups_for_days' => 7, 'keep_daily_backups_for_days' => 30, 'keep_weekly_backups_for_weeks' => 12, 'keep_monthly_backups_for_months' => 12]],
```

`routes/console.php`:

```php
Schedule::command('backup:run --only-db')->everySixHours()->onOneServer()->withoutOverlapping();
Schedule::command('backup:run')->dailyAt('03:30')->onOneServer();
Schedule::command('backup:clean')->dailyAt('04:30');
Schedule::command('backup:monitor')->dailyAt('09:00');
Schedule::command('cloudflare:reload')->daily(); // güvenilir proxy IP listesi
```

- Yedek kovası: **yalnızca yazma** yetkili anahtar (silme yetkisi yok) + kova tarafında nesne kilidi/versiyonlama → fidye yazılımı/sunucu ele geçirilmesine karşı.
- Medya CDN'deyse (Faz 15) R2 kovası için ayrı çapraz-hesap replikasyonu; uygulama yedeği yalnızca DB + özel dosyalar.
- `docs/RUNBOOK-RESTORE.md` (Faz 18'de yazılır) için prosedür taslağı bu fazda hazırlanır.

### 3.11 Log ve kişisel veri

- `bootstrap/app.php` → `$exceptions->dontFlash([...])` listesine `card_number`, `cvc`, `tc_kimlik`, `iban`, `token` eklenir.
- Özel `RedactSensitiveData` Monolog processor'ı: e-posta → `a***@d***.com`, telefon → son 2 hane, TC kimlik → tamamen maske.
- `activity('security')` kanalı: giriş başarısız/başarılı (admin), 2FA açma/kapama, rol değişimi, ödeme ayarı değişimi, yedek başarısızlığı, IP engeli.

---

## 4. Uygulama adımları

### 4.1 Hazırlık
- [ ] SECURITY.md'deki tüm kuralları bir kontrol tablosuna dök (kural → uygulandığı yer → test adı); bu dosyanın §7'sine bağla
- [ ] Mevcut tüm rotaları listele (`php artisan route:list --json`) ve her rotayı sınıflandır: herkese açık / müşteri / admin / callback
- [ ] Kayıt: **K-012 — CSP stratejisi** (nonce + strict-dynamic, mağaza/panel ayrı preset, report-only ile başlangıç) → DECISIONS.md

### 4.2 Başlıklar ve CSP
- [ ] `config/security.php` ve `.env.example` güvenlik bloğunu ekle
- [ ] `SecurityHeaders` middleware'ini yaz, `web` grubuna ekle; `X-Powered-By` kaldır
- [ ] `spatie/laravel-csp` kur, config yayımla; `StorefrontPreset`, `AdminPreset`, `MarketingPreset`, `PaymentHosts` yaz
- [ ] `Vite::useCspNonce()` bağla; Livewire `csp_safe => true`; varsayılan temada satır içi script/style ve `x-data` ifadelerini `Alpine.data` bileşenlerine taşı
- [ ] `/csp-report` uç noktası (throttle + boyut sınırı + örneklemeli log)
- [ ] 2 hafta report-only → raporları temizle → enforce (`CSP_REPORT_ONLY=false`)
- [ ] HSTS: staging'de `max-age=300` → canlıda 1 hafta sonra `31536000`; preload Faz 18 + 1 ay

### 4.3 Proxy, rate limit, bot koruması
- [ ] `monicahq/laravel-cloudflare` kur, `trustProxies` bağla, `cloudflare:reload` zamanla
- [ ] `RateLimitServiceProvider` ile adlandırılmış limiter'ları tanımla, rotalara/Fortify'a bağla
- [ ] Livewire aksiyonları için `EnforcesRateLimit` trait'i (kupon, sepete ekle, adres kaydet)
- [ ] `Turnstile` doğrulama kuralı + `<x-turnstile />` bileşeni; kayıt, iletişim, yorum, bülten, şifre sıfırlama formlarına ekle
- [ ] Cloudflare WAF taslak kuralları dokümante et (yönetici yolu, giriş, `/odeme/bildirim/*` için bot kuralı **atlama** istisnası) — uygulama Faz 18

### 4.4 Kimlik, yetki, oturum
- [ ] Filament paneline zorunlu MFA (TOTP + kurtarma kodları); 2FA kurmamış admin panele erişemez
- [ ] `RestrictAdminIp` middleware'i; panel + Horizon rotalarına uygula; 404 davranışı
- [ ] Admin hareketsizlik zaman aşımı (30 dk) middleware'i
- [ ] Oturum sertleştirme: secure cookie, site bazlı cookie adı, rol değişiminde diğer oturumları kapatma
- [ ] **Policy kapsama denetimi:** her Eloquent model için Policy var mı? Filament kaynakları `authorize` kullanıyor mu? Eksikleri tamamla
- [ ] **IDOR testleri:** müşteri A, müşteri B'nin sipariş/adres/fatura/iade kaydına erişemez (rota modeli bağlama + sorgu kapsamı `whereBelongsTo($user)`)
- [ ] Sipariş sorgulama (misafir): sipariş no + e-posta + imzalı bağlantı; sıralı ID tahmini mümkün değil (rota anahtarı `ulid`/`public_id`)

### 4.5 Girdi, çıktı, dosya
- [ ] **FormRequest kapsama denetimi:** controller/Livewire'da `$request->all()`/`validate()` dışı veri kullanımı yok; Pest arch testi ile kilitle
- [ ] `$fillable` denetimi: hiçbir modelde `$guarded = []` yok (arch testi)
- [ ] `stevebauman/purify` kur; zengin metin alanlarına cast; Blade'de `{!! !!}` kullanımlarını grep ile listele ve her birini temizlenmiş alana bağla
- [ ] `SafeImage` kural seti, `media-private` disk, SVG kapalı, imzalı indirme rotaları
- [ ] Toplu içe aktarma (CSV/Excel): formül enjeksiyonu (`=`, `+`, `-`, `@` ile başlayan hücreler) dışa aktarımda kaçışlanır

### 4.6 Ödeme
- [ ] `HandlePaymentCallbackAction`: imza → eşleşme → tutar → idempotency → durum geçişi (yukarıdaki 7 adım)
- [ ] CSRF istisnası yalnızca `odeme/bildirim/*`; bu rotalar `throttle:payment-callback`
- [ ] Ödeme anahtarlarını `PaymentSettings` içinde `encrypted()`; panelde maskeli gösterim; değişiklik aktivite kaydına
- [ ] Log maskeleme processor'ı ve `dontFlash` listesi

### 4.7 Gizli anahtarlar
- [ ] `.gitignore` doğrulaması: `.env*` (`.env.example` hariç), `auth.json`, `*.key`, `storage/*.key`
- [ ] Git ön-commit taraması önerisi: `gitleaks` (yerel hook, isteğe bağlı) + Faz 16 CI'da `gitleaks` adımı
- [ ] `APP_KEY` rotasyon prosedürü (`APP_PREVIOUS_KEYS` ile kesintisiz) → SECURITY.md'ye ekle
- [ ] Ödeme/yedek anahtarı rotasyon takvimi (yılda 1 + personel değişiminde)

### 4.8 Yedekleme
- [ ] `spatie/laravel-backup` kur; `backups` diski (R2/S3, ayrı hesap, yalnızca yazma anahtarı)
- [ ] Şifreleme parolası `BACKUP_ARCHIVE_PASSWORD` (parola yöneticisinde ayrıca saklanır — kaybı = yedek kaybı)
- [ ] Zamanlama, `backup:monitor` bildirimleri (e-posta, Faz 12 kanalı)
- [ ] Yerelde/staging'de **geri yükleme provası** ve süre ölçümü (RTO); prosedür taslağı

### 4.9 Süreç ve kapanış
- [ ] `roave/security-advisories` (dev) ekle; `composer check` betiğine `composer audit` ekle
- [ ] Pest arch: `arch()->preset()->security()` + proje kuralları (§6)
- [ ] `/security-review` skill'ini çalıştır; bulguları §8 tablosuna yaz ve kapat
- [ ] securityheaders.com ve Mozilla Observatory ile staging taraması (hedef A+/A)
- [ ] OWASP ZAP baseline taraması (staging, Docker ile tek seferlik) — yüksek bulgu yok
- [ ] SECURITY.md, ARCHITECTURE.md, CHANGELOG.md, PLAN.md güncelle

---

## 5. Kabul kriterleri

1. securityheaders.com: **A+** (staging, HTTPS); Mozilla Observatory: **≥ A**.
2. CSP **enforce** modunda; mağaza politikasında `unsafe-inline` ve `unsafe-eval` **yok**; son 7 günde gerçek kullanıcıdan CSP ihlali raporu yok.
3. SECURITY.md rate limit tablosundaki her uç nokta için limiti aşan isteğin 429 döndüğü test var.
4. Turnstile'sız (veya geçersiz token ile) kayıt/iletişim/yorum gönderimi reddediliyor (test).
5. 2FA kurmamış admin panel sayfalarına erişemiyor; izin listesi doluyken listede olmayan IP 404 alıyor (test).
6. Tüm müşteri kaynaklarında IDOR testi var ve geçiyor; her model için Policy mevcut (arch testi).
7. Ödeme callback'i: imzasız/hatalı imza → reddedilir; tutar uyuşmazlığı → sipariş ödenmiş olmaz; aynı callback iki kez → tek işlem (test).
8. Şifreli yedek uzak diske düşüyor, `backup:monitor` sağlıklı; yedekten temiz bir veritabanına geri yükleme yapıldı ve süresi kaydedildi.
9. `composer audit` ve `npm audit --audit-level=high` temiz; `/security-review` bulgularının tamamı kapalı veya gerekçeli kabul edildi.
10. Log dosyalarında kart, CVC, token, TC kimlik, tam e-posta bulunmuyor (örnek akış sonrası grep testi).

---

## 6. Test planı

| Tür | Test | Konum |
|---|---|---|
| Feature | Her yanıtta güvenlik başlıkları; HSTS yalnızca HTTPS + canlıda | `tests/Feature/Security/SecurityHeadersTest.php` |
| Feature | CSP başlığı nonce içeriyor; Vite script etiketlerinde aynı nonce | `CspTest.php` |
| Feature | Her adlandırılmış limiter: N+1'inci istek 429 (dataset ile) | `RateLimitTest.php` |
| Feature | Turnstile: `Http::fake` başarılı/başarısız/zaman aşımı | `TurnstileTest.php` |
| Feature | Admin MFA zorunluluğu, IP izin listesi (izinli/izinsiz/boş liste), Horizon IP kısıtı | `AdminAccessTest.php` |
| Feature | IDOR: sipariş, adres, fatura indirme, iade talebi (müşteri A ↔ B) | `IdorTest.php` |
| Feature | Ödeme callback: geçersiz imza, tutar farkı, para birimi farkı, tekrar callback, bilinmeyen sipariş | `PaymentCallbackSecurityTest.php` |
| Feature | Dosya yükleme: SVG, `.php.jpg`, sahte MIME, boyut aşımı reddi | `UploadSecurityTest.php` |
| Feature | Zengin metin: `<script>`, `onerror=`, `javascript:` temizlenir | `PurifyTest.php` |
| Feature | Oturum: girişte ID değişir; çerez `Secure`, `HttpOnly`, `SameSite=Lax` | `SessionSecurityTest.php` |
| Unit | Log maskeleme processor'ı | `tests/Unit/Support/Security/RedactSensitiveDataTest.php` |
| Arch | `security` preset; `$guarded = []` yok; Controller'da `DB::raw`/`whereRaw` yok (izinli liste hariç); `env()` yalnızca `config/` içinde | `tests/Arch/SecurityArchTest.php` |
| Manuel | securityheaders.com, Observatory, ZAP baseline, yedek geri yükleme provası | Staging |

---

## 7. SECURITY.md kural eşleme tablosu (uygulama sırasında doldurulacak)

| Kural | Uygulama | Test |
|---|---|---|
| Kart verisi saklanmaz | Driver iFrame/3D akışı, log maskeleme | `RedactSensitiveDataTest` |
| FormRequest | Arch kuralı | `SecurityArchTest` |
| Policy / IDOR | Policy'ler + sorgu kapsamı | `IdorTest` |
| CSP / XSS | Preset'ler + Purify | `CspTest`, `PurifyTest` |
| Ödeme callback | `HandlePaymentCallbackAction` | `PaymentCallbackSecurityTest` |
| … | … | … |

## 8. Güvenlik incelemesi bulguları

| Tarih | Bulgu | Önem | Durum |
|---|---|---|---|
| — | — | — | — |

---

## 9. Açık sorular

1. **Turnstile hata davranışı:** Cloudflare doğrulama servisine ulaşılamazsa form reddedilsin mi (fail-closed, öneri) yoksa rate limit ile kabul mü edilsin (fail-open)?
2. **Admin IP kısıtlaması:** Sabit IP'niz var mı? Yoksa kısıtlamayı kapalı bırakıp yalnızca 2FA + Cloudflare Access (Zero Trust, 50 kullanıcıya kadar ücretsiz) mı kullanalım?
3. **Yedek hedefi:** Cloudflare R2, Backblaze B2, AWS S3 veya yurt içi bir sağlayıcı? (KVKK yurt dışı aktarım açısından yurt içi tercih edilebilir — hukuki görüş gerekli.)
4. **Yedek sıklığı / RPO:** 6 saatte bir DB yedeği yeterli mi, yoksa MySQL binlog ile saatlik/anlık geri dönüş mü isteniyor?
5. **Müşteri 2FA:** müşteriler için isteğe bağlı mı kalsın, yoksa hiç sunulmasın mı (UX)?
6. **Filament sürümü:** Faz 3'te Filament 4 (yerleşik MFA) seçilirse ek 2FA paketi gerekmez — teyit.
7. **CSP rapor hedefi:** raporlar kendi uç noktamıza mı, yoksa Faz 18'de seçilecek hata izleme servisine mi (Sentry CSP raporlarını destekler) gitsin?
