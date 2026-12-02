# Faz 9 — Müşteri Hesabı: Uygulama Planı

> **Durum:** Taslak plan · **Bağımlılıklar:** Faz 2 (ayarlar, roller), Faz 5 (tema/Hesabım görünümleri), Faz 6 (sepet birleştirme, il/ilçe veri seti, adres yapısı), Faz 8 (siparişler), Faz 12 (e-posta bildirimleri — doğrulama/sıfırlama e-postaları bu fazda geçici olarak Laravel'in varsayılan bildirimleriyle gönderilir, Faz 12'de markalı şablona geçer), Faz 13 (KVKK aydınlatma/rıza kaydı).
> **Bağlantılı belgeler:** [PLAN.md](../PLAN.md) · [ARCHITECTURE.md](../ARCHITECTURE.md) · [SECURITY.md](../SECURITY.md) · [DECISIONS.md](../DECISIONS.md)
>
> ⚠️ **Hukuki not:** Bu plandaki KVKK ve mevzuat atıfları teknik tasarım içindir, **hukuki tavsiye değildir**. "🔎 Doğrulanacak" ile işaretli maddeler hukukçu veya resmi kaynakla (mevzuat.gov.tr, kvkk.gov.tr) teyit edilmeden canlıya alınmamalıdır.

---

## 1. Amaç ve kapsam

Müşterinin mağazada güvenli şekilde hesap açması, giriş yapması, adreslerini, siparişlerini, favorilerini ve stok bildirimlerini yönetmesi; KVKK kapsamındaki **verilerini indirme** ve **hesabını silme** haklarını self-servis kullanabilmesi.

**Kapsamda:**
- Kayıt, giriş, çıkış, "beni hatırla", şifre sıfırlama, şifre değiştirme, e-posta doğrulama, e-posta değiştirme.
- İsteğe bağlı müşteri 2FA (TOTP) — admin için zorunlu olan 2FA Faz 3'te Filament tarafında, burada müşteri için *opsiyonel*.
- Sosyal giriş: Google, Apple (ayarlardan aç/kapa).
- Adres defteri (teslimat / fatura; bireysel / kurumsal).
- Sipariş geçmişi, sipariş detayı, kargo takibi; misafir sipariş sorgulama.
- Favoriler (istek listesi).
- "Stok gelince haber ver".
- Oturum/cihaz listesi ve diğer cihazlardan çıkış.
- Veri indirme (taşınabilir JSON/ZIP) ve hesap silme (anonimleştirme).
- Misafir siparişlerini, doğrulanmış e-posta ile kayıt sonrası hesaba bağlama.

**Kapsam dışı:** Pazarlama izinleri (İYS) → Faz 13; e-posta şablon tasarımı → Faz 12; müşteri grupları/bayi fiyatı → Faz 10; RMA talep ekranı → Faz 8 (bu faz yalnızca Hesabım'da bağlantısını gösterir).

---

## 2. Temel mimari karar: müşteriler ayrı tablo + ayrı guard

**Öneri (yeni karar kaydı K-0xx olarak DECISIONS.md'ye eklenecek):**

| Seçenek | Artı | Eksi |
|---|---|---|
| **A. `customers` tablosu + `customer` guard** (önerilen) | Admin ve müşteri oturumları tamamen ayrık; müşteri hesabı ele geçirilse bile panele yol yok; `users` yalnızca personel; KVKK silme/anonimleştirme personeli etkilemez; ARCHITECTURE.md'deki `customers ─< orders` şemasıyla uyumlu | İki guard yönetimi; personel aynı zamanda müşteri ise iki hesap |
| B. Tek `users` tablosu + rol | Basit | Rol hatası = yetki yükseltme riski; panel ve mağaza aynı oturum çerezi; silme/anonimleştirme karmaşık |

- `config/auth.php`: `guards.customer` (session driver, `customers` provider), `passwords.customers` (broker, ayrı `customer_password_reset_tokens` tablosu).
- Fortify `guard => 'customer'`, `passwords => 'customers'`. Filament paneli `web` guard + `users` ile kalır (Fortify'a dokunmaz).
- Oturum çerezi ortak olsa da guard anahtarları farklıdır; yine de admin panelinin farklı yolda olması ve 2FA zorunluluğu korunur.

---

## 3. Paketler

| Paket | Neden | Not |
|---|---|---|
| `laravel/fortify` | ARCHITECTURE.md'de seçili; başsız (headless) — ekranları tema çizer; kayıt, giriş, sıfırlama, doğrulama, 2FA, şifre onayı hazır | `Fortify::loginView()` vb. `ThemeManager` üzerinden tema görünümü döndürür |
| `laravel/socialite` | Google OAuth | Ayar kapalıysa rota kayıt edilmez |
| `socialiteproviders/apple` | Apple ile giriş (JWT client secret) | Apple "Hide My Email" relay adresleri desteklenmeli |
| (mevcut) `spatie/laravel-activitylog` | Güvenlik olayları denetim izi (giriş, şifre değişimi, silme talebi) | Kişisel veri loglanmaz, yalnızca olay + müşteri id |
| (mevcut) `spatie/laravel-medialibrary` | Veri indirme ZIP'i private diskte değil — **kullanılmaz**; doğrudan `Storage::disk('private')` | — |
| (Faz 14) `ryangjchandler/laravel-cloudflare-turnstile` | Kayıt formu bot koruması | Faz 14'te gelmezse bu fazda kayıt formuna eklenir |

Ek paket **gerekmeyenler:** Sanctum (API yok), Jetstream/Breeze (tema sistemiyle çakışır).

---

## 4. Veri modeli

```
customers
  id, uuid (public referans — URL'lerde id yerine), first_name, last_name,
  email (unique, lower-case normalize), email_verified_at,
  phone (E.164, nullable), phone_verified_at (nullable, ileride SMS OTP),
  password (nullable — yalnızca sosyal girişle açılan hesap),
  two_factor_secret, two_factor_recovery_codes, two_factor_confirmed_at (Fortify, şifreli cast),
  remember_token, locale, customer_group_id (nullable, Faz 10),
  birth_date (nullable — toplanacaksa amaç belirtilmeli, KVKK veri minimizasyonu 🔎),
  last_login_at, last_login_ip (hash'li veya kısaltılmış — bkz. güvenlik),
  status (enum: active, suspended, pending_deletion, anonymized),
  deletion_requested_at, anonymized_at,
  created_at, updated_at
  index: email unique, status

customer_password_reset_tokens   (email PK, token, created_at)

social_accounts
  id, customer_id FK, provider (google|apple), provider_user_id,
  provider_email, provider_email_verified (bool), created_at, updated_at
  unique(provider, provider_user_id)
  -- access/refresh token SAKLANMAZ (yalnızca kimlik doğrulama için kullanılıyor)

addresses
  id, customer_id FK (cascade), label ("Ev", "İş"), type (enum: shipping, billing, both),
  first_name, last_name, phone,
  country_code (TR), province_id, district_id, neighbourhood_id (Faz 6 veri seti),
  address_line, postal_code (nullable),
  invoice_type (enum: individual, corporate),
  tc_identity_no (nullable, şifreli cast — e-Arşiv için gerekirse; 🔎 zorunluluk ve saklama doğrulanacak),
  company_name, tax_office, tax_number (nullable),
  is_default_shipping, is_default_billing, timestamps, soft deletes

wishlist_items
  id, customer_id FK, product_id FK, variant_id (nullable), created_at
  unique(customer_id, product_id, variant_id)

stock_alerts
  id, customer_id (nullable), email, variant_id FK, locale,
  token (unsubscribe/doğrulama için, hash'li), confirmed_at (nullable),
  notified_at (nullable), created_at
  unique(email, variant_id) where notified_at is null (uygulama seviyesinde)

data_export_requests
  id, customer_id FK, status (pending, processing, ready, expired, failed),
  file_path (private disk), expires_at, downloaded_at, created_at

customer_deletion_requests   (denetim için ayrı tutulur; anonimleştirmeden sonra da kalır)
  id, customer_ref (customer uuid — anonimleştirme sonrası bağ kopar), reason (nullable),
  requested_at, scheduled_for, completed_at, cancelled_at

orders.customer_id  (Faz 8'de nullable FK olarak tanımlı olmalı — misafir siparişler için)
orders.guest_access_token_hash (misafir sipariş takibi, Faz 8 ile birlikte)
```

> Siparişlerdeki adres/isim **sipariş anında kopyalanır** (ARCHITECTURE ilke 3). Adres defterinden adres silmek siparişi etkilemez.

---

## 5. Dosya listesi

### Domain — `app/Domain/Customer/`
```
Models/Customer.php                     (Authenticatable, MustVerifyEmail, TwoFactorAuthenticatable, Notifiable)
Models/Address.php
Models/SocialAccount.php
Models/WishlistItem.php
Models/StockAlert.php
Models/DataExportRequest.php
Models/CustomerDeletionRequest.php
Enums/CustomerStatus.php
Enums/AddressType.php
Enums/InvoiceType.php
Enums/SocialProvider.php
Data/AddressData.php                    (DTO — FormRequest'ten Action'a)
Data/RegistrationData.php
Data/SocialUserData.php
Actions/RegisterCustomerAction.php       (Fortify CreatesNewUsers bunu çağırır)
Actions/UpdateCustomerProfileAction.php
Actions/ChangeCustomerEmailAction.php    (yeni adrese doğrulama, eskiye bildirim)
Actions/ChangeCustomerPasswordAction.php (diğer oturumları kapatır)
Actions/ResetCustomerPasswordAction.php  (Fortify ResetsUserPasswords)
Actions/AuthenticateWithSocialAction.php (bul/bağla/oluştur kararı)
Actions/LinkSocialAccountAction.php
Actions/UnlinkSocialAccountAction.php    (şifresi yoksa son yöntem kaldırılamaz)
Actions/SaveAddressAction.php
Actions/DeleteAddressAction.php
Actions/SetDefaultAddressAction.php
Actions/AddToWishlistAction.php
Actions/RemoveFromWishlistAction.php
Actions/MergeGuestWishlistAction.php     (oturumdaki misafir favorileri girişte birleştir)
Actions/SubscribeStockAlertAction.php
Actions/DispatchStockAlertsAction.php    (stok > 0 olunca, Faz 4 StockReplenished event'i dinler)
Actions/ClaimGuestOrdersAction.php       (doğrulanmış e-posta ile eşleşen misafir siparişleri bağlar)
Actions/LookupGuestOrderAction.php       (sipariş no + e-posta → imzalı erişim)
Actions/RequestDataExportAction.php
Actions/BuildDataExportAction.php        (kuyrukta çalışır)
Actions/RequestAccountDeletionAction.php
Actions/CancelAccountDeletionAction.php
Actions/AnonymizeCustomerAction.php      (bekleme süresi sonunda; siparişleri koruyarak)
Actions/RevokeOtherSessionsAction.php
Events/CustomerRegistered.php
Events/CustomerEmailVerified.php
Events/CustomerEmailChanged.php
Events/CustomerPasswordChanged.php
Events/CustomerLoggedIn.php               (Laravel Login event'inden türetilir; yeni cihaz bildirimi için)
Events/SocialAccountLinked.php
Events/AccountDeletionRequested.php
Events/CustomerAnonymized.php
Events/DataExportReady.php
Listeners/ClaimGuestOrdersOnVerification.php
Listeners/MergeCartOnLogin.php            (Faz 6 MergeCartAction'ı çağırır)
Listeners/RecordSecurityActivity.php
Jobs/BuildDataExportJob.php
Jobs/AnonymizeDueCustomersJob.php         (zamanlanmış, günlük)
Jobs/PurgeExpiredDataExportsJob.php       (zamanlanmış, saatlik)
Exceptions/SocialAccountConflictException.php
```

### Policies — `app/Policies/` (veya `app/Domain/Customer/Policies/`)
```
AddressPolicy.php          (view/update/delete: $address->customer_id === $customer->id)
OrderPolicy.php            (Faz 8'de var; müşteri tarafı viewAsCustomer metodu eklenir)
WishlistItemPolicy.php
DataExportRequestPolicy.php (download: sahibi + status=ready + süresi dolmamış)
CustomerPolicy.php          (admin tarafı: ViewCustomers / ManageCustomers yetkileri)
```

### Notifications — `app/Domain/Customer/Notifications/` (Faz 12'de markalı şablona geçer)
```
VerifyCustomerEmail.php
ResetCustomerPassword.php
CustomerEmailChangedNotice.php      (ESKİ adrese: "e-postanız değişti, siz değilseniz…")
CustomerPasswordChangedNotice.php
NewDeviceLoginNotice.php            (isteğe bağlı, ayarlardan)
SocialAccountLinkedNotice.php
StockAvailableNotification.php
DataExportReadyNotification.php     (imzalı, süreli indirme bağlantısı)
AccountDeletionScheduledNotice.php  (iptal bağlantısıyla)
AccountDeletedNotice.php
```

### HTTP
```
app/Http/Controllers/Account/SocialAuthController.php     (redirect, callback)
app/Http/Controllers/Account/DataExportDownloadController.php
app/Http/Controllers/Account/GuestOrderController.php
app/Http/Controllers/Account/StockAlertConfirmController.php
app/Http/Requests/Account/*Request.php                    (her form için FormRequest)
app/Http/Middleware/EnsureCustomerIsActive.php            (suspended/pending_deletion engeli)
app/Actions/Fortify/{CreateNewCustomer,ResetCustomerPassword,UpdateCustomerPassword,UpdateCustomerProfileInformation}.php
                                                          (ince sarmalayıcı → Domain Action)
app/Providers/FortifyServiceProvider.php                  (tema görünümleri, rate limiter'lar)
routes/account.php                                        (hesap/ yolu, `auth:customer`, `verified` grupları)
```

### Livewire — `app/Livewire/Account/` (tema bağımsız mantık; görünümler `themes/*/views/account/`)
```
Dashboard.php
ProfileForm.php
ChangePasswordForm.php
ChangeEmailForm.php
TwoFactorSettings.php
AddressBook.php / AddressForm.php      (il → ilçe → mahalle bağımlı seçim)
OrderList.php / OrderDetail.php        (sayfalı, yalnızca kendi siparişleri)
Wishlist.php
WishlistToggle.php                     (ürün kartında kalp butonu; misafirde oturuma yazar)
StockAlertForm.php                     (ürün sayfasında)
ActiveSessions.php
SocialAccounts.php
PrivacyCenter.php                      (veri indir, hesabı sil, rıza durumu → Faz 13)
GuestOrderLookup.php
```

### Filament — `app/Filament/Resources/`
```
CustomerResource.php        (liste, detay, adresler/siparişler/favoriler relation manager'ları;
                             işlemler: askıya al, doğrulama e-postası yeniden gönder,
                             şifre sıfırlama bağlantısı gönder — ŞİFRE GÖRÜNTÜLEME/ATAMA YOK)
CustomerResource/RelationManagers/{Addresses,Orders,SocialAccounts}RelationManager.php
StockAlertResource.php      (salt okunur; en çok beklenen varyantlar raporu)
DataRequestsPage.php        (KVKK talepleri: export/silme durumları, Faz 13 başvuru kaydıyla bağlı)
```
Yetkiler: `Permissions::ViewCustomers`, `Permissions::ManageCustomers` (mevcut enum). Kişisel veri alanları (telefon, TCKN) Support rolünde maskeli gösterilir.

---

## 6. Akış tasarımları

### 6.1 Kayıt
1. `RegisterRequest`: ad, soyad, e-posta (`email:rfc,dns` — dns canlıda), şifre (`Password::min(10)->letters()->numbers()->uncompromised()`), **KVKK aydınlatma metni okundu** onay kutusu (onay ≠ açık rıza; Faz 13 ile ayrım), isteğe bağlı ticari ileti izni (ayrı, işaretsiz kutu — Faz 13 İYS'ye gider).
2. `RegisterCustomerAction` transaction içinde müşteri oluşturur, aydınlatma metni sürümünü `consent_records`'a (Faz 13) yazar, `CustomerRegistered` yayınlar.
3. Doğrulama e-postası kuyruktan gider; doğrulanmamış hesap: sipariş geçmişi hariç her şeyi kullanabilir mi? → **Öneri:** giriş yapabilir, ama sipariş geçmişi, misafir sipariş bağlama ve veri indirme `verified` middleware'i ister.
4. Aynı e-posta zaten kayıtlıysa **aynı başarı mesajı** gösterilir ve mevcut adrese "zaten hesabınız var, şifrenizi mi unuttunuz?" e-postası gönderilir (hesap numaralandırma önlemi).

### 6.2 Giriş
- Fortify `authenticateUsing`: e-posta normalize, `status` kontrolü (suspended → genel hata), başarılı girişte `session()->regenerate()` (Fortify yapar), `last_login_at`, `CustomerLoggedIn` event.
- Girişte sepet birleştirme (Faz 6) ve misafir favorileri birleştirme.
- 2FA etkinse Fortify challenge ekranı (tema görünümü).

### 6.3 Sosyal giriş — hesap ele geçirme önlemli karar tablosu
| Durum | Davranış |
|---|---|
| `social_accounts`'ta (provider, provider_user_id) var | O müşteriyle giriş |
| Yok; aynı e-postalı müşteri **yok** | Yeni müşteri oluştur; `email_verified_at` yalnızca sağlayıcı e-postayı doğrulanmış bildiriyorsa (`email_verified` claim) doldurulur |
| Yok; aynı e-postalı müşteri **var** ve sağlayıcı e-postası doğrulanmış **ve** mevcut hesabın e-postası doğrulanmış | **Otomatik bağlama YOK.** "Bu e-postayla hesabınız var; şifrenizle giriş yapıp Hesabım > Bağlı hesaplar'dan bağlayın" mesajı. (Önerilen en güvenli yol; açık soru §11) |
| Sağlayıcı e-postası doğrulanmamış | Mevcut hesaba asla bağlanmaz |
- OAuth `state` parametresi Socialite ile zorunlu (stateless kullanılmaz). Apple callback'i `POST` olduğu için o rota CSRF istisnası alır ama `state` + Apple `id_token` imzası doğrulanır.
- Son giriş yöntemi (şifresi olmayan hesapta tek sosyal hesap) kaldırılamaz; önce şifre belirlenir.

### 6.4 E-posta değiştirme
Şifre onayı (`password.confirm`) → yeni adrese imzalı doğrulama bağlantısı (60 dk) → onaylanana kadar eski e-posta geçerli → onayda eski adrese bildirim + o anki diğer oturumlar kapatılır.

### 6.5 Şifre sıfırlama
- Fortify broker; token 60 dk; tek kullanımlık; e-posta var/yok fark etmeksizin aynı yanıt.
- Sıfırlama sonrası: tüm oturumlar + "beni hatırla" token'ı yenilenir (`remember_token` döndürülür), `CustomerPasswordChanged`.

### 6.6 Sipariş geçmişi / takibi
- `OrderList` sorgusu **her zaman** `Customer::orders()` ilişkisi üzerinden (global `where customer_id = auth id`); route model binding `orders/{order:number}` + `OrderPolicy::viewAsCustomer`.
- Misafir sorgulama: sipariş no + e-posta → eşleşirse sipariş e-postasına **imzalı süreli bağlantı** gönderilir (sayfada doğrudan gösterilmez → numara tahmini ile kişisel veri sızmaz). Alternatif: sipariş onay e-postasındaki imzalı bağlantı (`URL::temporarySignedRoute`, 30 gün) — Faz 8 ile birlikte.
- Kargo takibi: Faz 8 `shipments` tablosundan; takip bağlantısı kargo firmasına dış link.

### 6.7 Favoriler
- Misafir: oturumda en fazla 50 ürün id'si; girişte `MergeGuestWishlistAction`.
- Üye: `wishlist_items`; ürün yayından kalkarsa listede "artık satışta değil" olarak gösterilir.
- Favorilerden "indirime girdi" bildirimi → **pazarlama iletisi sayılabilir**, Faz 13 İYS iznine bağlı (🔎 Doğrulanacak).

### 6.8 Stok gelince haber ver
- Misafir de abone olabilir; misafir için **çift onay** (onay bağlantısı) — başkası adına abonelik ve kötüye kullanım engeli.
- Stok 0 → >0 geçişinde `DispatchStockAlertsAction` kuyrukta, varyant başına parti halinde (chunk) gönderir, `notified_at` işaretler; tek seferlik bildirimdir.
- Talep edilen tek seferlik bilgilendirme olduğu için ticari ileti izni gerekmeyebilir; e-postada başka ürün tanıtımı **yapılmaz** (🔎 Doğrulanacak).

### 6.9 Veri indirme (KVKK md. 11 — bilgi talep hakkı; taşınabilirlik GDPR kadar açık değildir 🔎)
1. Şifre onayı → `RequestDataExportAction` (24 saatte en fazla 1 talep).
2. `BuildDataExportJob`: profil, adresler, siparişler (kopyalanmış veriler), favoriler, stok alarmları, rıza kayıtları, bağlı sosyal hesaplar (yalnızca sağlayıcı adı) → JSON + okunabilir HTML özet → ZIP, `private` disk, rastgele dosya adı.
3. `DataExportReadyNotification`: imzalı, 48 saat geçerli bağlantı; indirme ayrıca **oturum + sahiplik** kontrolü ister (bağlantı sızsa bile tek başına yetmez).
4. Süresi dolan dosyalar `PurgeExpiredDataExportsJob` ile silinir.

### 6.10 Hesap silme
1. Şifre onayı (sosyal hesapta: yeniden OAuth veya e-posta onay bağlantısı) + açık uyarı ekranı.
2. Açık (ödenmemiş/kargodaki/iade sürecindeki) sipariş varsa silme engellenir, kullanıcıya bilgi verilir.
3. `status = pending_deletion`, **bekleme süresi** (öneri 14 gün, ayarlardan) — bu sürede giriş yapınca iptal teklif edilir.
4. `AnonymizeCustomerAction` (transaction):
   - `customers`: ad/soyad → "Silinmiş Müşteri", e-posta → `deleted+{uuid}@invalid`, telefon/doğum tarihi/2FA/şifre null, status `anonymized`.
   - Adresler, favoriler, stok alarmları, sosyal hesaplar, oturumlar, export dosyaları **silinir**.
   - **Siparişler silinmez**: vergi/ticari defter saklama yükümlülükleri nedeniyle sipariş satırındaki kopyalanmış fatura bilgileri saklanır, `customer_id` null'lanır. (VUK md. 253 — 5 yıl, TTK md. 82 — 10 yıl, Mesafeli Sözleşmeler Yönetmeliği kayıt saklama süreleri — 🔎 **süreler ve hangi alanların kalacağı hukukçuyla doğrulanacak**; Faz 13 saklama-imha politikasıyla bağlanacak.)
   - Faz 13 rıza kayıtları: geri çekme kaydı saklanır (ispat yükü), İYS'ye ret bildirimi gönderilir.
5. `AccountDeletedNotice` anonimleştirmeden **önce** eski adrese gönderilir.

### 6.11 Kampanya kural motoru ile etkileşim (Faz 10)
Bu faz motoru uygulamaz; motorun ihtiyaç duyduğu **müşteri bağlamını** sağlar:
- `customers.customer_group_id` → `CartContext::$customerGroupId` (bayi/toptan fiyatı ve grup koşulu). Alan fillable değildir; yalnızca panelden atanır.
- "İlk sipariş" koşulu için `Customer::hasPlacedOrders()` + e-posta hash'i (misafir/çoklu hesap kötüye kullanımını Faz 10 ele alır).
- Kişiye özel kupon (`coupons.customer_id`) Hesabım > Kuponlarım'da listelenir (Faz 10 ile birlikte); kuponun başka müşteriye gösterilmemesi `CouponPolicy` ile.
- Hesap anonimleştirmede `promotion_redemptions.customer_id` null'lanır, sayaçlar korunur (kullanım limiti istatistikleri bozulmaz).

---

## 7. Sıralı uygulama adımları

### 7.1 Hazırlık
- [ ] DECISIONS.md'ye "Müşteriler ayrı tablo + `customer` guard" karar kaydı (onay sonrası)
- [ ] `config/auth.php`: `customer` guard, `customers` provider ve password broker
- [ ] `private` disk tanımı (`storage/app/private`, web'den erişilemez) — yoksa ekle
- [ ] `CustomerSettings` (spatie settings): `registration_enabled`, `social_google_enabled`, `social_apple_enabled`, `customer_2fa_enabled`, `deletion_grace_days`, `new_device_login_notice`, `require_verified_email_for_checkout`
- [ ] Settings migration (`database/settings/`)

### 7.2 Veri katmanı
- [ ] `customers`, `customer_password_reset_tokens`, `social_accounts`, `addresses`, `wishlist_items`, `stock_alerts`, `data_export_requests`, `customer_deletion_requests` migration'ları
- [ ] Modeller, enum'lar, `$fillable` açık listeleri, şifreli cast'ler (`two_factor_*`, `tc_identity_no`)
- [ ] Factory'ler (`CustomerFactory` durumları: unverified, social, withTwoFactor, pendingDeletion)
- [ ] Faz 8 `orders.customer_id` FK'sının `customers`'a işaret ettiğini doğrula

### 7.3 Kimlik doğrulama (Fortify)
- [ ] `composer require laravel/fortify` + `FortifyServiceProvider`
- [ ] `config/fortify.php`: guard `customer`, home `account.dashboard`, prefix yok, özellikler: registration, resetPasswords, emailVerification, updateProfileInformation, updatePasswords, twoFactorAuthentication (`confirm` + `confirmPassword`)
- [ ] Fortify görünümlerini `ThemeManager` üzerinden bağla (`account.auth.login` vb.)
- [ ] `app/Actions/Fortify/*` → Domain Action sarmalayıcıları
- [ ] Rate limiter'lar: `customer-login`, `customer-register`, `customer-password-reset`, `two-factor`
- [ ] `EnsureCustomerIsActive` middleware
- [ ] Hesap numaralandırmayı önleyen kayıt/sıfırlama yanıtları
- [ ] Giriş sonrası `MergeCartOnLogin`, `MergeGuestWishlistAction`

### 7.4 E-posta doğrulama ve değiştirme
- [ ] `MustVerifyEmail` + `VerifyCustomerEmail` bildirimi (kuyrukta)
- [ ] `ChangeCustomerEmailAction` + imzalı onay rotası + eski adrese bildirim
- [ ] `ClaimGuestOrdersOnVerification` dinleyicisi

### 7.5 Sosyal giriş
- [ ] `laravel/socialite`, `socialiteproviders/apple` kurulumu; `config/services.php` anahtarları `.env`'den
- [ ] `SocialAuthController` (redirect/callback), Apple POST callback için dar CSRF istisnası
- [ ] `AuthenticateWithSocialAction` karar tablosu (§6.3)
- [ ] Bağla/kaldır ekranı (`SocialAccounts` Livewire)

### 7.6 Hesabım ekranları
- [ ] `routes/account.php` (`/hesabim/...` — Türkçe slug'lar, rota adları İngilizce)
- [ ] Dashboard, profil, şifre, e-posta, 2FA, aktif oturumlar
- [ ] Adres defteri + `AddressPolicy` + Faz 6 il/ilçe/mahalle bileşeni
- [ ] Sipariş listesi/detay + `OrderPolicy::viewAsCustomer`
- [ ] Misafir sipariş sorgulama (`GuestOrderLookup`) + imzalı bağlantı
- [ ] Varsayılan tema (`sade`) görünümleri + `zarif` için en az giriş/kayıt ezmesi (tema sistemini doğrulamak için)

### 7.7 Favoriler ve stok alarmı
- [ ] `WishlistToggle`, `Wishlist` bileşenleri; misafir oturum desteği
- [ ] `SubscribeStockAlertAction` + çift onay (misafir) + `StockAlertForm`
- [ ] Faz 4 stok olayına (`StockReplenished`/`VariantBackInStock`) dinleyici → `DispatchStockAlertsAction`

### 7.8 KVKK self-servis
- [ ] `PrivacyCenter` ekranı
- [ ] Veri indirme: Action → Job → bildirim → indirme controller'ı → temizlik job'ı
- [ ] Hesap silme: talep, bekleme süresi, iptal, `AnonymizeDueCustomersJob` (scheduler'a ekle)
- [ ] `routes/console.php` zamanlama: `AnonymizeDueCustomersJob` (günlük 03:00), `PurgeExpiredDataExportsJob` (saatlik)

### 7.9 Yönetim paneli
- [ ] `CustomerResource` + relation manager'lar + maskeleme
- [ ] Askıya alma / yeniden aktif etme (aktivite kaydı ile)
- [ ] KVKK talepleri sayfası
- [ ] `StockAlertResource` raporu

### 7.10 Kapanış
- [ ] Pest testleri (§8), Pint, Larastan temiz
- [ ] Güvenlik incelemesi (`/security-review`) — §9 kontrol listesi
- [ ] SECURITY.md (rate limit tablosu, hesap güvenliği bölümü), ARCHITECTURE.md (veri modeli), CHANGELOG.md, PLAN.md güncellemesi

---

## 8. Pest test planı

**Unit**
- `AuthenticateWithSocialAction`: karar tablosunun her satırı (mevcut bağlantı, yeni müşteri, e-posta çakışması → exception, doğrulanmamış sağlayıcı e-postası).
- `AnonymizeCustomerAction`: kişisel alanlar temizlenir, siparişler kalır ve `customer_id` null olur, adresler silinir; idempotent (iki kez çalışınca hata yok).
- `CustomerStatus` geçişleri.

**Feature**
- Kayıt: başarılı; zayıf/sızdırılmış şifre reddi (`Password::uncompromised` Http::fake ile); mevcut e-posta → aynı yanıt + "zaten hesabınız var" bildirimi (`Notification::fake`).
- Giriş: doğru/yanlış şifre, askıya alınmış hesap, 6. denemede 429, oturum id'si değişir (session fixation).
- Admin (`web` guard) oturumuyla müşteri sayfaları açılamaz; müşteri oturumuyla `/yonetim` açılamaz.
- Şifre sıfırlama: var/yok e-postada aynı yanıt; token tek kullanımlık; sıfırlama sonrası diğer oturumlar düşer.
- E-posta değiştirme: onaylanmadan eski e-posta geçerli; eski adrese bildirim gider.
- 2FA: etkinleştirme onay ister; challenge yanlış kodda reddeder; recovery code tek kullanımlık.
- **IDOR:** Müşteri A, Müşteri B'nin adresini görüntüleyemez/güncelleyemez/silemez (403/404); B'nin sipariş numarasıyla detay açılamaz; B'nin export dosyası indirilemez (imzalı URL olsa bile).
- Misafir sipariş sorgu: yanlış e-postada aynı genel yanıt; imzalı bağlantı süresi dolunca 403; rate limit.
- Favoriler: misafir oturumu → girişte birleşir, tekrar eden kayıt oluşmaz.
- Stok alarmı: misafir onaysız kayıt bildirim almaz; stok gelince tek bildirim, ikinci stok artışında tekrar gitmez.
- Veri indirme: job ZIP üretir, içerik başka müşterinin verisini içermez; 48 saat sonra temizlenir; 24 saatte ikinci talep reddedilir.
- Hesap silme: açık sipariş varken engellenir; bekleme süresinde giriş → iptal mümkün; süre dolunca job anonimleştirir (`travelTo`).
- Doğrulama: `verified` gerektiren sayfalar doğrulanmamış hesapta e-posta doğrulama ekranına yönlendirir.
- Filament: Support rolü müşteri telefonunu maskeli görür; Editor rolü `CustomerResource`'a erişemez.

**Arch (Pest arch testleri)**
- `App\Livewire\Account` ve `App\Http\Controllers\Account` doğrudan `Customer::create/update` çağırmaz → yalnızca `App\Domain\Customer\Actions`.
- `App\Domain` → `Illuminate\Http\Request` kullanmaz.

---

## 9. Güvenlik notları

**Hesap ele geçirme (ATO)**
- Sızdırılmış şifre kontrolü (`uncompromised()`), en az 10 karakter.
- Giriş rate limit: 5/dk/(IP+e-posta) + 20/saat/e-posta (dağıtık deneme için) — SECURITY.md tablosuna eklenecek.
- Sosyal girişte e-posta eşleşmesiyle **otomatik bağlama yok** (§6.3); OAuth `state` zorunlu.
- E-posta/şifre değişikliği, 2FA kapatma, sosyal hesap bağlama → `password.confirm` (3 saat geçerlilik yerine öneri: 15 dk) + eski adrese bildirim.
- Şifre değişince `Auth::logoutOtherDevices()` + `remember_token` yenileme.
- Yeni cihazdan giriş bildirimi (isteğe bağlı ayar).
- Hesap numaralandırma: kayıt, sıfırlama, misafir sipariş sorgu yanıtları e-postanın var olup olmadığını açığa çıkarmaz.
- Oturum: `secure`, `httpOnly`, `SameSite=Lax`, girişte regenerate; oturum listesi için `sessions` tablosu yerine Redis kullanılıyor → "aktif oturumlar" için `customer_sessions` meta kaydı veya `database` oturum sürücüsüne geçiş gerekebilir (**açık soru**).

**IDOR**
- Tüm müşteri sorguları ilişki üzerinden (`$customer->addresses()->findOrFail()`), asla `Address::find($id)`.
- Public URL'lerde artan id yerine `uuid` / sipariş numarası; ama numara tahmin edilebilir olduğundan **yetki her zaman Policy ile**.
- Livewire: `#[Locked]` public özellikler (adres id, sipariş id) — istemcinin değiştirmesini engelle; her action'da tekrar `authorize()`.
- Export indirme: imzalı URL **ve** oturum sahibi kontrolü.

**Diğer**
- Toplu atama: `status`, `email_verified_at`, `customer_group_id` hiçbir zaman fillable değil.
- `last_login_ip`: KVKK minimizasyonu için tam IP yerine güvenlik amacıyla sınırlı süre (örn. 90 gün) saklanır, sonra silinir (🔎 saklama süresi doğrulanacak; 5651 sayılı Kanun trafik kayıtları yükümlülüğü ile ilişkisi 🔎).
- Loglarda e-posta/telefon/TCKN yazılmaz; aktivite kaydında yalnızca müşteri id.
- Bot koruması: kayıt, misafir sipariş sorgu, stok alarmı formlarında Turnstile + honeypot.
- E-posta doğrulama ve imzalı bağlantılar `APP_KEY` ile imzalı; `APP_KEY` rotasyonu planı Faz 14'te.

---

## 10. Kabul kriterleri

- [ ] Müşteri kayıt olup e-postasını doğrulayabiliyor, giriş/çıkış, şifre sıfırlama ve değiştirme çalışıyor; tüm e-postalar kuyruktan gidiyor.
- [ ] Admin ve müşteri oturumları birbirinin alanına erişemiyor (testle kanıtlı).
- [ ] Google ile giriş çalışıyor (ayar açıksa); e-posta çakışmasında otomatik bağlama yapılmıyor. Apple ayarı açılabilir durumda (canlı anahtar kullanıcıdan).
- [ ] Adres defteri bireysel/kurumsal fatura bilgisiyle çalışıyor, Faz 6 checkout'unda seçilebiliyor.
- [ ] Müşteri yalnızca kendi sipariş/adres/favori/export kaydını görebiliyor (IDOR testleri yeşil).
- [ ] Misafir siparişi sipariş no + e-posta ile güvenli şekilde sorgulanabiliyor; kayıt + doğrulama sonrası hesaba bağlanıyor.
- [ ] Favoriler misafirde oturumda tutuluyor, girişte birleşiyor.
- [ ] Stok gelince bildirim tek sefer ve yalnızca onaylı aboneliklere gidiyor.
- [ ] Veri indirme ZIP'i üretilip süreli bağlantıyla indirilebiliyor, süresi dolunca siliniyor.
- [ ] Hesap silme bekleme süresiyle çalışıyor; anonimleştirme sonrası sipariş kayıtları korunuyor, kişisel veriler temizleniyor.
- [ ] Rate limit'ler SECURITY.md tablosuyla uyumlu ve test edilmiş.
- [ ] `composer check` temiz; güvenlik incelemesi bulguları kapatılmış.

---

## 11. Açık sorular

1. **Guard ayrımı** (§2) onaylanıyor mu? Personelin aynı e-postayla müşteri hesabı açması serbest mi?
2. Sosyal girişte e-posta çakışmasında: güvenli yol (önce şifreyle giriş, sonra bağlama) mı, yoksa "mevcut adrese onay e-postası gönder, onaylanınca bağla" akışı mı?
3. Doğrulanmamış e-postayla sipariş verilebilir mi? (Misafir checkout zaten açık — `guest_checkout` ayarı.)
4. Telefon zorunlu mu, SMS OTP ile doğrulanacak mı (Faz 12 SMS sağlayıcısına bağlı)?
5. Hesap silmede bekleme süresi kaç gün? Bekleme süresi KVKK başvurularına 30 gün içinde yanıt yükümlülüğüyle (KVKK md. 13 🔎) uyumlu olmalı.
6. Anonimleştirme sonrası siparişlerde hangi alanlar (ad, adres, TCKN/VKN) yasal saklama için kalacak? → Faz 13 saklama-imha politikası + hukukçu.
7. Aktif oturum listesi için oturum sürücüsü Redis'te kalırken meta kaydı mı tutulacak, yoksa `database` sürücüsüne mi geçilecek?
8. TCKN toplanacak mı? (e-Arşiv faturada bireysel alıcı için belirli tutar üzeri zorunluluk 🔎 — Faz 8 e-fatura entegrasyonuyla birlikte karar verilmeli.)
9. Doğum tarihi gibi "doğum günü kuponu" amaçlı alanlar toplanacak mı? (Amaç bağlılığı, ayrı açık rıza gerekebilir 🔎.)
