# Faz 3 — Yönetim Paneli (Filament) · Uygulama Planı

> Üst plan: [../PLAN.md](../PLAN.md) → Faz 3 · Mimari: [../ARCHITECTURE.md](../ARCHITECTURE.md) · Güvenlik: [../SECURITY.md](../SECURITY.md) · Kararlar: [../DECISIONS.md](../DECISIONS.md)
>
> **İşaretler:** `[ ]` yapılmadı · `[x]` tamamlandı · `[~]` devam ediyor · `[-]` iptal/ertelendi
> **"Doğrulanacak"** etiketi: Filament sürümüne özgü bir API'nin adı/imzası bu planı yazarken kurulu paketten kontrol edilemedi (Filament henüz kurulu değil). Uygulama sırasında `vendor/filament` içinden ya da resmi dokümandan teyit edilip plan güncellenecek.

---

## 1. Amaç ve kapsam

**Amaç:** Mağaza yöneticilerinin kod yazmadan siteyi yönetebileceği, güvenli (zorunlu 2FA, rol/yetki, denetim izi), sade ve markaya göre renk alan bir yönetim paneli kurmak. Sonraki fazların (Katalog, Sipariş, İçerik…) Filament kaynaklarını ekleyeceği **iskelet ve kuralları** bu fazda koymak.

### Kapsam (bu fazda yapılacak)

| # | Başlık | Çıktı |
|---|---|---|
| 1 | Filament kurulumu | `admin` paneli, yol `config('store.admin_path')` (varsayılan `/yonetim`) |
| 2 | Panel teması | Marka adı/logosu `store()`'dan, ana renk `AdminSettings::primary_color`'dan |
| 3 | Gösterge paneli | Dashboard sayfası + widget altyapısı; bu fazda **gerçek veriye dayanan** widget'lar: Sistem durumu, Son aktiviteler, Hoş geldin/özet. Satış/sipariş/düşük stok/ziyaretçi widget'ları için yer ve sözleşme (bkz. §1 kapsam dışı) |
| 4 | Ayarlar sayfaları | Genel, Ticari, SEO, E-posta, Panel (yeni `AdminSettings`) — `spatie/laravel-settings` ile |
| 5 | Kullanıcı & rol yönetimi | `UserResource` (yönetici kullanıcılar), rol atama; roller ve yetkiler **kodda** (`Roles`/`Permissions` enum) — panelde salt okunur yetki matrisi |
| 6 | Aktivite kaydı ekranı | `ActivityResource` (salt okunur, filtreli, değişiklik farkı görünümü) |
| 7 | Zorunlu 2FA | Filament yerleşik çok faktörlü doğrulama (TOTP uygulaması + kurtarma kodları), panel için zorunlu |
| 8 | Panel dil seçimi | Kullanıcı başına `locale` (TR varsayılan, EN), middleware ile uygulanır |
| + | Güvenlik ekleri | Giriş denemesi sınırı, isteğe bağlı IP izin listesi (env), Horizon'u panel yoluna ve menüsüne bağlama, ilk yönetici oluşturma komutu |

### Kapsam dışı (bilerek bırakılanlar)

- **Satış, sipariş ve ziyaretçi widget'ları** gerçek veriyle → sipariş verisi Faz 8'de, ziyaretçi verisi Faz 11'de (analitik) gelir. Bu fazda sahte/örnek veri gösteren widget **yazılmaz**; yalnızca `app/Filament/Widgets` yapısı ve `ViewReports` yetkisine bağlı görünürlük kuralı hazırlanır.
- **Düşük stok widget'ı** → Faz 4 (stok tablosu orada oluşur; Faz 4 planında adım olarak var).
- **Kargo ve ödeme ayar sayfaları** → ilgili ayar sınıfları Faz 6/7'de oluşur; sayfaları da orada eklenir. Bu fazda Ayarlar kümesi (cluster) bunları sonradan alacak şekilde kurulur.
- **Tema seçimi / tema ayarları sayfası** → Faz 5.
- **Müşteri hesapları** (mağaza kullanıcıları) → Faz 9. Bu faz yalnızca **yönetici** kullanıcıları yönetir.
- **İçerik çevirisi için dil değiştirici** (ürün adını EN girmek vb.) → Faz 4 (çevrilebilir alanlar orada başlar). Faz 3'teki dil seçimi yalnızca **panel arayüz dilidir**.
- **Rol oluşturma/düzenleme arayüzü** → roller koddaki tek kaynaktan gelir (bkz. Karar önerisi K-015). Özel rol ihtiyacı çıkarsa ayrı karar.
- Yönetici IP kısıtlamasının **panelden** yönetimi (kilitlenme riski) → env üzerinden yapılır.

---

## 2. Ön koşullar / bağımlılıklar

| Gereken | Durum (2026-11-29 itibarıyla kodda) | Not |
|---|---|---|
| Laravel 13.44, Livewire 4.4, PHP 8.3+ | ✅ kurulu | Filament 5 Livewire 4 ister |
| `spatie/laravel-settings` 3.10 + ayar sınıfları (`General`, `Commerce`, `Seo`, `Mail`) | ✅ `app/Settings`, `database/settings/2026_11_29_000001_create_store_settings.php` | Ayar sayfaları bunları düzenler |
| `Store` servisi + `store()` yardımcısı | ✅ `app/Support/Store/Store.php` | Panel adı, admin yolu, logo |
| `Roles` / `Permissions` enum + `RolesAndPermissionsSeeder` | ✅ `app/Support/Auth` | Tüm panel yetkileri buradan |
| `Gate::before` → Süper Admin her şeye yetkili | ✅ `AppServiceProvider` | **Dikkat:** Policy'deki "kendini silemez" gibi kurallar Süper Admin için devreye girmez → bu kurallar Action'da da korunmalı (bkz. §8) |
| `spatie/laravel-activitylog` 5.1 + `activity_log` tablosu, ayar değişikliği kaydı | ✅ | v5'te trait yolu `Spatie\Activitylog\Models\Concerns\LogsActivity`, seçenekler `Spatie\Activitylog\Support\LogOptions` |
| `spatie/laravel-medialibrary` 11 + `media` tablosu | ✅ | Logo/favicon yükleme |
| Redis kuyruk + Horizon (`HORIZON_PATH=yonetim/horizon`, `viewHorizon` gate) | ✅ | Panel menüsüne bağlanacak |
| Faz 2 maddeleri: olay altyapısı, hook noktaları | ⚪ bekliyor | Faz 3 için engel değil. PLAN.md'deki Faz 2 durumu (Money, ayarlar, roller yapılmış görünüyor) faz başlamadan güncellenmeli |
| Git ilk commit (Faz 0) | ⚪ bekliyor | Filament kurulumu büyük değişiklik → **öncesinde commit önerilir** |

---

## 3. Kurulacak paketler

| Paket | Sürüm (varsayım) | Neden |
|---|---|---|
| `filament/filament` | `^5.0` — **doğrulanacak** (Laravel 13 + Livewire 4 desteği, güncel kararlı sürüm) | Yönetim paneli (K-002). Filament 5, Livewire 4 tabanlı nesildir; API'si büyük ölçüde Filament 4 ile aynıdır (Schemas, yerleşik MFA). |
| `filament/spatie-laravel-settings-plugin` | Filament ile aynı ana sürüm — **doğrulanacak** | `SettingsPage` sınıfı: ayar sınıflarını doğrudan form olarak düzenler |
| `filament/spatie-laravel-media-library-plugin` | Filament ile aynı ana sürüm — **doğrulanacak** | Logo/favicon (ve Faz 4'te ürün görselleri) için `SpatieMediaLibraryFileUpload` |
| `pragmarx/google2fa` (+ QR için `bacon/bacon-qr-code`) | Filament'in istediği sürüm — **doğrulanacak** | Filament'in TOTP (uygulama ile 2FA) sağlayıcısı bu paketleri ister; Filament bağımlılık olarak getirmiyorsa ayrıca kurulur |
| `pestphp/pest-plugin-livewire` (dev) | Pest 5 uyumlu — **doğrulanacak** | Filament sayfalarını `livewire()` ile test etmek (alternatif: `Livewire::test()`, eklentisiz) |

**Bilinçli olarak kurulmayanlar:** Üçüncü parti aktivite kaydı eklentisi (kendi salt okunur kaynağımız yeterli ve bağımlılık riski yok), dil değiştirici eklentisi (tek kolon + middleware yeterli), Filament Shield (roller kodda; Shield'in veritabanı tabanlı yetki üretimi mevcut enum yaklaşımıyla çakışır).

---

## 4. Veri modeli

### 4.1 `users` tablosuna eklenecek kolonlar

Migration: `database/migrations/2026_xx_xx_000001_add_admin_columns_to_users_table.php`

| Kolon | Tip | Index | Açıklama |
|---|---|---|---|
| `locale` | `string(5)` default `'tr'` | — | Panel arayüz dili (`tr`, `en`) |
| `is_active` | `boolean` default `true` | index | Pasif kullanıcı panele giremez. Yönetici **silinmez, pasifleştirilir** (denetim izinde `causer` korunur) |
| `app_authentication_secret` | `text` nullable | — | TOTP gizli anahtarı, model cast'i `encrypted` — kolon adı Filament sözleşmesine göre **doğrulanacak** |
| `app_authentication_recovery_codes` | `text` nullable | — | Kurtarma kodları, cast `encrypted:array` (Filament kodları hash'liyorsa ona uyulur — **doğrulanacak**) |
| `last_login_at` | `timestamp` nullable | — | Güvenlik görünürlüğü (kullanıcı listesinde) |
| `deleted_at` | `softDeletes()` | — | Yanlışlıkla silmeye karşı; pratikte `is_active` kullanılır |

> Not: `last_login_ip` kolonu **eklenmez** (KVKK — veri minimizasyonu). IP, gerekirse yalnızca giriş olayının aktivite kaydında tutulur ve `activitylog.clean_after_days` (365) ile silinir.

### 4.2 Yeni ayar grubu: `admin` (`AdminSettings`)

Settings migration: `database/settings/2026_xx_xx_000002_create_admin_settings.php`

| Alan | Tip | Varsayılan | Açıklama |
|---|---|---|---|
| `primary_color` | `string` (hex) | `'#7a4b2a'` (tesbih için kehribar-kahve) | Panelin ana rengi |
| `default_locale` | `string` | `'tr'` | Yeni yöneticilerin varsayılan panel dili |
| `session_lifetime_minutes` | `int` | `120` | Panelde hareketsizlik süresi — **açık soru** (§10), uygulanırsa middleware ile |

> IP izin listesi **ayar değil, config**: `config/store.php` → `'admin_allowed_ips' => env('ADMIN_ALLOWED_IPS')` (virgüllü IP/CIDR). Panelden yanlış girilip herkesin kilitlenmesini önlemek için (Karar önerisi K-014).

### 4.3 Filament'in ihtiyaç duyduğu tablolar

| Tablo | Komut | Neden |
|---|---|---|
| `notifications` | `php artisan make:notifications-table` | Filament veritabanı bildirimleri (Faz 4 içe/dışa aktarma bitince bildirim, Faz 8 yeni sipariş) |
| `job_batches`, `failed_jobs` | Laravel iskeletinde mevcut (`0001_01_01_000002_create_jobs_table.php`) — kontrol edilecek | Faz 4 içe/dışa aktarma |

### 4.4 İlişkiler

- `User` —< `activity_log` (`causer`, morph) — mevcut.
- `User` >—< `roles` (spatie/permission, mevcut). **Kural:** yönetici kullanıcının tam olarak **bir** rolü olur (formda tekli seçim). Çoklu rol ihtiyacı açık soru.

---

## 5. Oluşturulacak / değişecek dosyalar

### Panel ve tema
| Dosya | Görev |
|---|---|
| `app/Providers/Filament/AdminPanelProvider.php` | Panel tanımı: `id('admin')`, `path(config('store.admin_path'))`, `login()`, `passwordReset()`, `profile()`, MFA, renkler, marka, navigasyon grupları, middleware |
| `bootstrap/providers.php` | `AdminPanelProvider` kaydı (Filament kurulum komutu ekler) |
| `resources/css/filament/admin/theme.css` + `vite.config.js` girişi | Özel Filament teması (Tailwind 4) — yalnızca gerekirse (`php artisan make:filament-theme`, **doğrulanacak**) |
| `app/Filament/Support/NavigationGroup.php` (enum) | Menü grupları tek yerde: `Catalog` (Katalog), `Sales` (Satış), `Customers` (Müşteriler), `Content` (İçerik), `Marketing` (Pazarlama), `Settings` (Ayarlar), `System` (Sistem) — sonraki fazlar bunu kullanır |
| `lang/tr/admin.php`, `lang/en/admin.php` | Panel metinleri (menü, etiketler). Filament'in kendi Türkçe çevirileri paketle gelir |

### Dashboard ve widget'lar
| Dosya | Görev |
|---|---|
| `app/Filament/Pages/Dashboard.php` | Özel dashboard (widget sırası, sütun düzeni) |
| `app/Filament/Widgets/StoreOverviewWidget.php` | Mağaza adı, aktif tema, para birimi, bakım modu, dil — `store()`'dan |
| `app/Filament/Widgets/SystemHealthWidget.php` | Kuyruk (Horizon durumu), başarısız iş sayısı, cache sürücüsü — yalnızca `ViewSystem` |
| `app/Filament/Widgets/LatestActivityWidget.php` | Son 10 aktivite — yalnızca `ViewActivity` |

### Ayarlar (Settings cluster)
| Dosya | Ayar sınıfı | Yetki |
|---|---|---|
| `app/Filament/Clusters/Settings/SettingsCluster.php` | — | `ManageSettings` |
| `app/Filament/Clusters/Settings/Pages/ManageGeneralSettings.php` | `GeneralSettings` | `ManageSettings` |
| `app/Filament/Clusters/Settings/Pages/ManageCommerceSettings.php` | `CommerceSettings` | `ManageSettings` |
| `app/Filament/Clusters/Settings/Pages/ManageSeoSettings.php` | `SeoSettings` | `ManageSettings` |
| `app/Filament/Clusters/Settings/Pages/ManageMailSettings.php` | `MailSettings` | `ManageSettings` |
| `app/Filament/Clusters/Settings/Pages/ManageAdminSettings.php` | `AdminSettings` | `ManageSettings` |
| `app/Settings/AdminSettings.php` | yeni ayar sınıfı | — |
| `app/Domain/Shared/Validation/SettingsRules.php` | Ayar alanlarının doğrulama kuralları (form + test ortak kaynak) | — |

### Kullanıcılar, roller, aktivite
| Dosya | Görev |
|---|---|
| `app/Filament/Resources/Users/UserResource.php` | Yönetici kullanıcı kaynağı (Filament 4/5 klasör düzeni — **doğrulanacak**) |
| `app/Filament/Resources/Users/Pages/{ListUsers,CreateUser,EditUser}.php` | `handleRecordCreation` / `handleRecordUpdate` → Action çağırır |
| `app/Filament/Resources/Users/Schemas/UserForm.php` | Ad, e-posta, rol (tekli seçim, `Roles::label()`), dil, aktif; şifre yalnızca oluştururken / "şifre sıfırlama bağlantısı gönder" eylemi |
| `app/Filament/Resources/Users/Tables/UsersTable.php` | Kolonlar: ad, e-posta, rol rozeti, 2FA aktif mi, son giriş, aktif; filtre: rol, aktif |
| `app/Filament/Pages/RolesOverview.php` | Salt okunur rol × yetki matrisi (`Roles::cases()` × `Permissions::cases()`) |
| `app/Filament/Resources/Activities/ActivityResource.php` (+ `Pages/ListActivities`, `Pages/ViewActivity`) | Salt okunur aktivite kaydı; filtre: log adı, kullanıcı, olay, tarih aralığı, kayıt türü |
| `app/Domain/Administration/Actions/CreateAdminUserAction.php` | Kullanıcı + rol, transaction, aktivite kaydı |
| `app/Domain/Administration/Actions/UpdateAdminUserAction.php` | Bilgi + rol değişimi; rol değişikliği ayrıca loglanır |
| `app/Domain/Administration/Actions/DeactivateAdminUserAction.php` | Pasifleştirme; kendini ve **son aktif Süper Admin'i** pasifleştirmeyi engeller; oturumlarını kapatır |
| `app/Domain/Administration/Actions/ResetAdminTwoFactorAction.php` | Kilitlenen yöneticinin 2FA'sını sıfırlama (yalnızca Süper Admin), loglanır |
| `app/Domain/Administration/Exceptions/AdminUserException.php` | `cannotDeactivateSelf()`, `lastSuperAdmin()`, `cannotAssignRole()` |
| `app/Domain/Administration/Data/AdminUserData.php` | Readonly DTO (name, email, role: `Roles`, locale, isActive, ?password) |
| `app/Policies/UserPolicy.php` | Bkz. §8 |
| `app/Policies/ActivityPolicy.php` | `viewAny`/`view` → `ViewActivity`; diğerleri `false` |
| `app/Http/Requests/Admin/StoreAdminUserRequest.php` | Kural kaynağı: `AdminUserRules` (Filament formu ve ileride komut/API aynı kuralları kullanır) |
| `app/Domain/Administration/Validation/AdminUserRules.php` | Ortak kurallar (e-posta benzersiz, `Password::defaults()`, rol `Rule::enum(Roles::class)`) |

### Middleware, olay dinleyicileri, komut
| Dosya | Görev |
|---|---|
| `app/Http/Middleware/RestrictAdminIp.php` | `config('store.admin_allowed_ips')` doluysa `Symfony\Component\HttpFoundation\IpUtils::checkIp()`; değilse geçer. 404 döner (panelin varlığını sızdırmamak için) |
| `app/Http/Middleware/SetPanelLocale.php` | `auth()->user()?->locale ?? AdminSettings::default_locale` → `app()->setLocale()` |
| `app/Listeners/Admin/RecordAdminLogin.php` | `Illuminate\Auth\Events\Login` → `last_login_at`, aktivite (`log_name: auth`) |
| `app/Listeners/Admin/RecordFailedAdminLogin.php` | `Illuminate\Auth\Events\Failed` → aktivite (e-posta maskeli, şifre **asla**) |
| `app/Console/Commands/MakeAdminCommand.php` | `php artisan store:make-admin` — ilk Süper Admin'i etkileşimli oluşturur (şifre gizli prompt). Faz 17 kurulum sihirbazı bunu yeniden kullanır |
| `config/store.php` | `admin_allowed_ips` anahtarı |
| `config/horizon.php` | `path` → `env('HORIZON_PATH', trim(env('ADMIN_PATH','yonetim'),'/').'/horizon')` (admin yolu değişince Horizon da taşınsın) |
| `.env.example` | `ADMIN_ALLOWED_IPS=` (boş) |
| `app/Models/User.php` | `FilamentUser` (`canAccessPanel`), MFA arayüzleri (**doğrulanacak**: `HasAppAuthentication`, `HasAppAuthenticationRecovery`), `LogsActivity`, `SoftDeletes`, cast'ler, `#[Fillable]` güncellemesi (`locale`, `is_active` — **MFA kolonları fillable olmaz**) |
| `database/factories/UserFactory.php` | `admin()`, `superAdmin()`, `editor()`, `support()`, `inactive()`, `withTwoFactor()` state'leri |
| `database/seeders/DevelopmentAdminSeeder.php` | **Yalnızca local** ortamda örnek yöneticiler (şifreler `.env`'den veya rastgele + konsola tek sefer) — üretimde çalışmaz |
| `routes/console.php` | `Schedule::command('activitylog:clean')->daily()` (v5 komut adı **doğrulanacak**) |

---

## 6. Uygulama adımları

> Her adım bir oturumda bitirilebilir. Her adım sonunda: `composer check` yeşil, `docs/CHANGELOG.md` notu, PLAN.md işaretlemesi.

### A. Hazırlık
- [ ] **A1.** Faz 0'daki ilk git commit'i yap (kurulum öncesi temiz geri dönüş noktası). PLAN.md'de Faz 2 durumunu gerçek koda göre güncelle (Money, ayarlar, roller, Store tamamlandı).
- [ ] **A2.** Filament sürümünü doğrula: `composer show filament/filament --all` ile Laravel 13 + Livewire 4 uyumlu en güncel kararlı sürümü seç; DECISIONS.md'ye **K-012 (Filament sürümü)** ekle. Bu plandaki "doğrulanacak" API'leri bu sürümün dokümanıyla karşılaştır ve plana not düş.

### B. Kurulum ve panel iskeleti
- [ ] **B1.** `composer require filament/filament` → `php artisan filament:install --panels` (panel id: `admin`). Oluşan `AdminPanelProvider`'ı `app/Providers/Filament/` altında bırak; `path(config('store.admin_path'))` yap (**`store()` değil `config()`**: panel sağlayıcısı boot'ta DB'ye dokunmamalı — `migrate` sırasında ayar tablosu yokken patlamasın).
- [ ] **B2.** `User` modeline `FilamentUser` ekle: `canAccessPanel()` = `is_active && roles()->exists()` (yalnızca `Roles` enum'undaki rollerden biri). Rolü olmayan kullanıcı 403 almalı.
- [ ] **B3.** Kullanıcı tablosu migration'ı (§4.1) + `UserFactory` state'leri + `store:make-admin` komutu. Testler: komut Süper Admin oluşturur, aynı e-postayla ikinci kez çalışınca hata verir.
- [ ] **B4.** Horizon'u panele bağla: `config/horizon.php` path'i admin yolundan türet; panel menüsüne `NavigationItem` "Kuyruk (Horizon)" (`System` grubu, yalnızca `can(Permissions::ViewSystem->value)`, yeni sekmede). Mevcut Horizon testi geçmeye devam etmeli.
- [ ] **B5.** `NavigationGroup` enum'u ve `lang/{tr,en}/admin.php`; panelde `->navigationGroups([...])` sırası.

### C. Güvenli giriş
- [ ] **C1.** Filament yerleşik MFA: `->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: true)` (**sınıf/parametre adları doğrulanacak**). `User`'a ilgili arayüz ve metotlar, şifreli cast'ler. İlk girişte 2FA kurulumuna zorlandığını test et.
- [ ] **C2.** Kurtarma akışı: kurtarma kodlarıyla giriş; `ResetAdminTwoFactorAction` + Kullanıcı tablosunda "2FA'yı sıfırla" eylemi (yalnızca Süper Admin, onay modalı, loglanır).
- [ ] **C3.** Giriş denemesi sınırı: Filament login'in yerleşik throttle değerini kontrol et (**doğrulanacak**, SECURITY.md hedefi 5/dk/IP+e-posta). Yetersizse özel `Login` sayfası sınıfıyla `RateLimiter` anahtarı `ip|email` olacak şekilde ez.
- [ ] **C4.** `RecordAdminLogin` / `RecordFailedAdminLogin` dinleyicileri; `last_login_at`. Başarısız girişte e-posta maskelenir (`o***@ornek.com`), şifre/token asla loglanmaz.
- [ ] **C5.** `RestrictAdminIp` middleware (panel `->middleware([...])` ve Horizon `middleware` listesine). Proxy arkasında doğru IP için `trustProxies` notu SECURITY.md'ye. `ADMIN_ALLOWED_IPS` boşken davranış değişmez.
- [ ] **C6.** Şifre sıfırlama (`->passwordReset()`) ve profil sayfası (`->profile()`): yönetici kendi adını, şifresini, dilini ve 2FA'sını yönetir. Şifre kuralı `Password::defaults()` (üretimde `uncompromised()`).

### D. Panel teması ve dil
- [ ] **D1.** `AdminSettings` sınıfı + settings migration (§4.2).
- [ ] **D2.** Marka: `->brandName(fn () => store()->name())`, logo `GeneralSettings::logo_path` varsa `Storage::url()`; favicon. Renk: `AdminSettings::primary_color` → `Color::hex()` ile birincil renk. Renk/marka **istek anında** okunmalı (closure veya `bootUsing`/`FilamentColor::register` — **hangisinin desteklendiği doğrulanacak**). Ayar tablosu yokken (ilk kurulum) varsayılana düş (`try/catch` değil, `Schema::hasTable` de değil: ayar okuma `Store` üzerinden ve güvenli varsayılanla).
- [ ] **D3.** Gerekirse özel tema CSS'i (`make:filament-theme`) — yalnızca tasarım ihtiyacı çıkarsa; Tailwind 4 / Vite 8 uyumu **doğrulanacak**.
- [ ] **D4.** `SetPanelLocale` middleware'i panel middleware listesine; profil sayfasına "Panel dili" alanı (tr/en). Filament'in ve `laravel-lang`'ın TR çevirilerinin göründüğünü kontrol et; eksik kalan metinleri `lang/tr/admin.php`'ye ekle.

### E. Ayarlar sayfaları
- [ ] **E1.** `filament/spatie-laravel-settings-plugin` kur; `SettingsCluster` (ikon, `Settings` grubu, `canAccess` → `ManageSettings`).
- [ ] **E2.** `ManageGeneralSettings`: mağaza adı (zorunlu, max 100), slogan, logo & favicon (`FileUpload`, `public` disk, yalnızca png/jpg/webp, **SVG yok**, max 2 MB; yol ayar alanına yazılır), e-posta (`email:rfc`), telefon/WhatsApp (E.164 desenli), adres, sosyal bağlantılar (`KeyValue` veya platform başına `url` alanı, yalnızca `https://`), bakım modu (onay modalı).
- [ ] **E3.** `ManageCommerceSettings`: para birimi (`Currency::options()`), KDV dahil fiyat, varsayılan KDV oranı (`vat_rates` içinden seçilmeli), KDV oranları listesi (`TagsInput`, 0–100 tamsayı), 30 gün en düşük fiyat, stokta olmayanları göster, misafir checkout. **Para birimi kilidi:** Faz 4'ten sonra ürün varsa para birimi değiştirilemez (alan `disabled` + açıklama) — bu kural Faz 4'te devreye alınır, burada yer tutucu `CanChangeCurrency` sorgusu.
- [ ] **E4.** `ManageSeoSettings` (başlık şablonu `%s` içermeli; indeksleme anahtarı üretimde kapatılırken uyarı) ve `ManageMailSettings` (gönderen adresi `email`, bildirim adresleri listesi; "Test e-postası gönder" eylemi kuyrukta).
- [ ] **E5.** `ManageAdminSettings` (renk seçici `ColorPicker` hex, varsayılan dil). Ayar kaydı → mevcut `SettingsSaved` dinleyicisi aktiviteye yazıyor; ek olarak **hangi alanların değiştiği** (eski→yeni, gizli alanlar hariç) kayda eklenir. Not: Ayar sayfaları eklentinin `save()` akışını kullanır; bu, "Filament yalnızca Action çağırır" ilkesine bilinçli istisnadır (ayar sınıfının kendisi mantık taşımaz) → DECISIONS.md **K-013**.

### F. Kullanıcı ve rol yönetimi
- [ ] **F1.** `AdminUserData`, `AdminUserRules`, `AdminUserException` ve üç Action (Create/Update/Deactivate) — önce birim/feature testleriyle (Action'lar Filament'ten bağımsız test edilir).
- [ ] **F2.** `UserPolicy` + `ActivityPolicy` kaydı (`Gate::policy()` AppServiceProvider'da; `Activity` spatie modeli olduğu için otomatik keşif çalışmaz).
- [ ] **F3.** `UserResource` (form, tablo, sayfalar). Oluştur/Düzenle sayfaları `handleRecordCreation`/`handleRecordUpdate` ile Action çağırır; tablo eylemleri: Düzenle, Pasifleştir/Aktifleştir, Şifre sıfırlama bağlantısı gönder, 2FA sıfırla. **Silme eylemi yok.** Rol seçeneklerini aktör yetkisine göre süz (`UserPolicy::assignRole`).
- [ ] **F4.** `RolesOverview` sayfası: tablo halinde rol × yetki (✓/—), Süper Admin satırı "tüm yetkiler". Yetkiler `Permissions` enum'una Türkçe `label()` eklenerek gösterilir (enum'a `label()` metodu ekle — mevcut değerler değişmez).

### G. Aktivite kaydı ekranı
- [ ] **G1.** `User` modeline `LogsActivity`: yalnızca `name`, `email`, `locale`, `is_active`; `logOnlyDirty()`, `dontSubmitEmptyLogs()`; **şifre, remember_token, 2FA alanları asla**.
- [ ] **G2.** `ActivityResource`: liste (tarih, kullanıcı, log adı, açıklama, konu türü/ID), filtreler, `ViewActivity` sayfasında `properties.old` / `properties.attributes` farkı tablo halinde. Oluştur/düzenle/sil **tanımlanmaz** (`canCreate(): false`, eylem yok) — Gate::before Süper Admin'e her yeteneği verdiği için Policy'ye güvenilmez, eylemin hiç olmaması gerekir.
- [ ] **G3.** Saklama: `activitylog.clean_after_days = 365` korunur, temizleme komutu zamanlanır.

### H. Dashboard
- [ ] **H1.** Özel `Dashboard` sayfası + `StoreOverviewWidget`, `SystemHealthWidget` (`ViewSystem`), `LatestActivityWidget` (`ViewActivity`). Her widget `canView()` ile yetki kontrolü yapar.
- [ ] **H2.** Sonraki fazlar için sözleşme: satış/sipariş widget'ları `ViewReports` yetkisine bağlanacak; "ziyaretçi" verisinin kaynağı açık soru (§10). Bu kural ARCHITECTURE.md'de "Yönetim paneli" başlığı altına yazılır.

### I. Kapanış
- [ ] **I1.** Pest mimari testleri (§7.4) ve tüm test planı yeşil; `composer check` (Pint, Larastan seviye 5, Pest) temiz.
- [ ] **I2.** Güvenlik incelemesi (`/security-review` veya ilgili skill) — bulgular kapatılır.
- [ ] **I3.** Dokümanlar: ARCHITECTURE.md (panel yapısı, NavigationGroup, Action deseni), SECURITY.md (2FA, IP listesi, trustProxies, giriş logu), DECISIONS.md (K-012…K-015), README (ilk yönetici: `php artisan store:make-admin`), CHANGELOG, PLAN.md Faz 3 işaretleri.

---

## 7. Test planı (Pest)

Konum: `tests/Feature/Admin/*`, `tests/Unit/Domain/Administration/*`, `tests/Arch/*`. Filament sayfaları `livewire(...)` (veya `Livewire::test`) ile test edilir; testler `RolesAndPermissionsSeeder` ile başlar.

### 7.1 Unit
- `AdminUserRules`: geçersiz e-posta, var olan e-posta, zayıf şifre (üretim kuralları ile), enum dışı rol reddedilir.
- `RestrictAdminIp`: boş liste → geçer; tek IP, CIDR (`10.0.0.0/24`), IPv6 eşleşmesi; eşleşmeyen → 404.
- `SetPanelLocale`: kullanıcı `en` → `app()->getLocale() === 'en'`; misafir → `AdminSettings::default_locale`.
- `Permissions::label()` her case için boş olmayan değer döner.

### 7.2 Feature — erişim ve kimlik doğrulama
- Misafir `/yonetim` → giriş sayfasına yönlenir.
- Rolü olmayan kullanıcı → 403; pasif (`is_active=false`) yönetici → 403.
- Her rol (`SuperAdmin`, `Admin`, `Editor`, `Support`) 2FA kurulu iken dashboard'a erişir.
- 2FA kurulu olmayan yönetici girişten sonra **MFA kurulum sayfasına zorlanır**, başka panel sayfasına gidemez.
- Yanlış TOTP kodu reddedilir; kurtarma kodu bir kez kullanılabilir.
- 6. başarısız giriş denemesi throttle edilir.
- Başarılı giriş `last_login_at`'i günceller ve `auth` log'u yazar; başarısız giriş log'unda şifre yok, e-posta maskeli.
- `ADMIN_PATH=panel-xyz` ile panel yeni yolda çalışır, `/yonetim` 404 (config override ile).
- IP listesi doluyken listede olmayan IP → panel ve Horizon 404.

### 7.3 Feature — kaynaklar ve sayfalar
- **Ayarlar:** Admin `ManageGeneralSettings` formunu doldurup kaydeder → `GeneralSettings` güncellenir, `settings` log'u yazılır; Editör ve Destek → 403. Geçersiz e-posta/hex renk/`%s` içermeyen başlık şablonu → form hatası. SVG logo yüklemesi reddedilir.
- **Ticari ayarlar:** Varsayılan KDV oranı `vat_rates` dışında seçilemez.
- **Kullanıcılar:**
  - Admin yönetici listesini görür; Editör → 403 (liste ve `/yonetim/users/{id}/edit` doğrudan URL — **IDOR**).
  - Admin, Süper Admin kullanıcının düzenleme sayfasını açamaz (doğrudan URL → 403).
  - Admin, rol seçeneklerinde `super-admin` görmez; istek manipüle edilip gönderilse bile Action `cannotAssignRole` fırlatır.
  - Kullanıcı kendini pasifleştiremez (Süper Admin dahil — Action kuralı).
  - Son aktif Süper Admin pasifleştirilemez / rolü düşürülemez.
  - Oluşturulan şifre hash'li saklanır; rol değişikliği aktivite kaydında görünür.
  - Pasifleştirilen yöneticinin oturumları sonlandırılır (sonraki istekte 403).
- **Aktivite:** `ViewActivity` olmayan Editör → 403; liste filtreleri çalışır; kaynakta oluştur/düzenle/sil rotası **yok** (rota listesi testi).
- **Dashboard widget'ları:** `SystemHealthWidget` Editör'e görünmez, Admin'e görünür.
- **Horizon menü öğesi:** yalnızca `ViewSystem` olanlara görünür; mevcut `RolesTest` Horizon testi geçer.
- **Komut:** `store:make-admin` Süper Admin oluşturur, rol atar; tekrar aynı e-posta → hata kodu.

### 7.4 Mimari testleri (Pest `arch()`)
- `App\Filament` → `Illuminate\Support\Facades\DB` kullanmaz.
- `App\Domain` → `Filament` ve `Livewire` ad alanlarına bağımlı olmaz.
- `App\Domain\*\Actions` sınıfları `final` ve tek public `handle()` (veya `__invoke`) metoduna sahip.
- Her `App\Filament\Resources\*Resource` için bir Policy kayıtlı (yardımcı test: `Gate::getPolicyFor($resource::getModel())` boş değil).

---

## 8. Güvenlik notları

**Yetki eşlemesi (mevcut `Permissions` enum'u ile):**

| Ekran / işlem | Yetki | Roller (mevcut `Roles::permissions()`) |
|---|---|---|
| Panele giriş | `canAccessPanel`: aktif + herhangi bir `Roles` rolü | Hepsi |
| Ayarlar kümesi | `ManageSettings` | Süper Admin, Admin |
| Kullanıcılar, Roller sayfası | `ManageUsers` | Süper Admin, Admin |
| Aktivite kaydı, Son aktiviteler widget'ı | `ViewActivity` | Süper Admin, Admin |
| Horizon, Sistem durumu widget'ı | `ViewSystem` | Süper Admin, Admin |
| (sonraki fazlar) satış widget'ları | `ViewReports` | Süper Admin, Admin |

**`UserPolicy` kuralları:**
- `viewAny`, `view`, `create` → `ManageUsers`.
- `update(actor, target)` → `ManageUsers` **ve** (`target` Süper Admin değil **veya** `actor` Süper Admin).
- `assignRole(actor, Roles $role)` → `SuperAdmin` ve `Admin` rollerini yalnızca Süper Admin atar; Admin yalnızca `Editor`/`Support` atar (açık soru §10).
- `deactivate(actor, target)` → `update` + `actor ≠ target`.
- `delete`, `forceDelete`, `restore` → `false` (pasifleştirme kullanılır).

**Kritik:** `Gate::before` Süper Admin için tüm yetenekleri `true` yapar; bu yüzden "kendini pasifleştiremez", "son Süper Admin korunur" kuralları **Policy'de değil `DeactivateAdminUserAction`/`UpdateAdminUserAction` içinde** domain kuralı olarak uygulanır (exception). Salt okunur kaynaklarda (Aktivite) yazma eylemleri **hiç tanımlanmaz**.

**IDOR:** Filament kayıtları rota parametresiyle bulur; her sayfada Policy uygulandığı (`authorize`) doğrulanır ve doğrudan URL testleri yazılır. Süper Admin kayıtları Admin'in listesinde görünür ama düzenleme bağlantısı/eylemi gizlenir **ve** sayfa 403 döner.

**Toplu atama:** `User::$fillable` → `name`, `email`, `password`, `locale`, `is_active`. MFA kolonları ve `roles` fillable değil; roller yalnızca Action'da `syncRoles()` ile.

**Doğrulama:** Tüm form alanlarında sunucu tarafı kural (Filament `->rules()` + ortak `*Rules` sınıfları). Livewire istemci durumu manipüle edilebilir; disabled/hidden alanlar sunucuda da yok sayılır (`dehydrated(false)`).

**Dosya yükleme (logo/favicon):** MIME + uzantı (png, jpg, webp, ico), boyut sınırı, **SVG kapalı**, dosya adı rastgeleleştirilir.

**Oturum:** Pasifleştirmede ve şifre değişikliğinde diğer oturumlar sonlandırılır (`sessions` tablosu/Redis; `Auth::logoutOtherDevices` veya oturum kayıtlarını silme — sürücüye göre **doğrulanacak**). Panel çerezleri `secure` + `SameSite=Lax` (üretim).

**Panel yolu:** `ADMIN_PATH` tahmin edilmesi zor bir değere ayarlanabilir; bu güvenlik değil gizleme önlemidir, asıl koruma 2FA + yetki + throttle.

**Loglama:** Şifre, TOTP gizli anahtarı, kurtarma kodu, oturum token'ı **asla** loglanmaz. Ayar farkı loglanırken ileride eklenecek şifreli ayar alanları (ödeme anahtarları) `***` ile maskelenir — bu kural şimdiden `SettingsSaved` dinleyicisine konur.

**Horizon:** `viewHorizon` gate mevcut; yerel ortamda açık olması Horizon varsayılanı — kabul edilebilir. Üretimde girişsiz erişim 403.

---

## 9. Kabul kriterleri

1. `/yonetim` (veya `ADMIN_PATH`) altında Filament paneli Türkçe açılır; marka adı ve logosu ayarlardan, ana renk `AdminSettings`'ten gelir; renk değişikliği sayfa yenilemesiyle uygulanır.
2. 2FA'sı olmayan hiçbir yönetici panelde işlem yapamaz; kurtarma kodu ve Süper Admin tarafından 2FA sıfırlama çalışır.
3. Dört rolün her biri yalnızca §8 tablosundaki ekranları görür; doğrudan URL ile erişim denemeleri 403 döner (testlerle kanıtlı).
4. Genel, Ticari, SEO, E-posta ve Panel ayarları formdan kaydedilir, doğrulama hataları Türkçe gösterilir, her kayıt aktivite kaydında değişen alanlarla görünür.
5. Yönetici oluşturma, düzenleme, rol atama, pasifleştirme çalışır; kendini pasifleştirme, son Süper Admin'i kaldırma ve Admin'in Süper Admin ataması engellenir.
6. Aktivite kaydı filtrelenebilir, ayrıntıda eski/yeni değer farkı görünür, kayıtlar panelden değiştirilemez/silinemez.
7. Dashboard'da yalnızca gerçek veriye dayanan widget'lar vardır ve yetkiye göre görünür.
8. Kullanıcı panel dilini TR/EN arasında değiştirebilir, tercih kalıcıdır.
9. `ADMIN_ALLOWED_IPS` tanımlıyken listede olmayan IP panel ve Horizon'a erişemez.
10. `php artisan store:make-admin` ile temiz kurulumda ilk Süper Admin oluşturulabilir.
11. `composer check` temiz; Faz 3 testleri yeşil; güvenlik incelemesi bulguları kapalı; dokümanlar güncel.

---

## 10. Açık sorular / kullanıcıya sorulacak kararlar

1. **Filament sürümü:** Filament 5 (Livewire 4) varsayıldı. Kurulum anında güncel kararlı sürüm ve Laravel 13 desteği teyit edilecek — onay?
2. **Müşteri ile yönetici ayrımı (Faz 9'u etkiler):** Müşteriler aynı `users` tablosunda mı (rolsüz kullanıcı = müşteri), yoksa ayrı `customers` tablosu + ayrı guard mı? **Öneri:** ayrı `customers` tablosu ve `customer` guard'ı (ARCHITECTURE.md'deki veri modeliyle uyumlu; panel ve mağaza kimlikleri tamamen ayrışır, KVKK silme işlemleri yönetici kayıtlarına dokunmaz).
3. **Admin, başka Admin atayabilsin mi?** Öneri: Hayır, `Admin` ve `SuperAdmin` rollerini yalnızca Süper Admin atar.
4. **Bir yöneticinin birden fazla rolü olabilir mi?** Öneri: Hayır (tek rol, yetki matrisi sade kalır).
5. **2FA yöntemi:** Yalnızca uygulama (Google Authenticator vb.) mı, yoksa e-posta koduyla 2FA da seçenek olsun mu? Öneri: uygulama + kurtarma kodları; e-posta kodu yedek olarak kapalı (e-posta hesabı ele geçirilirse 2FA anlamını yitirir).
6. **Ziyaretçi widget'ının veri kaynağı:** GA4 Data API mi, sunucu tarafı basit sayaç mı, Plausible/Umami gibi gizlilik dostu bir araç mı? (Faz 11 kararı; dashboard'da yer ayrıldı.)
7. **Panel arayüz dilleri:** TR + EN yeterli mi?
8. **Hareketsizlik zaman aşımı:** Panel için ayrı oturum süresi (ör. 120 dk) istiyor musunuz, yoksa genel `SESSION_LIFETIME` yeterli mi?
9. **Varsayılan panel rengi:** Tesbih sitesi için kehribar-kahve `#7a4b2a` önerildi — marka rengi belli mi?
10. **IP kısıtlaması** yalnızca `.env` üzerinden (önerilen) mi olsun, panelden de yönetilebilsin mi (kilitlenme riski)?

---

### Önerilen karar kayıtları (DECISIONS.md'ye uygulama sırasında eklenecek)
- **K-012** Filament 5 (sürüm teyidiyle) — yönetim paneli sürümü.
- **K-013** Ayar sayfaları `spatie/laravel-settings-plugin`'in kaydetme akışını kullanır (Action ilkesine bilinçli istisna; ayar sınıfları mantık taşımaz).
- **K-014** Yönetici IP izin listesi `.env`/config'te tutulur, panelden düzenlenmez.
- **K-015** Roller ve yetkiler kodda tek kaynaktır (`Roles`/`Permissions` enum); panelde salt okunur, Filament Shield kullanılmaz.
