# Faz 12 — Bildirimler (E-posta, SMS, Panel): Uygulama Planı

> **Durum:** Taslak plan · **Bağımlılıklar:** Faz 1 (Redis kuyruk + Horizon), Faz 2 (`MailSettings`, olay altyapısı, `Store`), Faz 3 (Filament veritabanı bildirimleri), Faz 5 (tema — e-posta markalama renk/logo), Faz 6 (terk edilmiş sepet kaydı), Faz 7–8 (ödeme ve sipariş olayları), Faz 9 (müşteri hesabı bildirimleri), Faz 13 (İYS izni — pazarlama iletileri ve terk edilmiş sepet hatırlatması buna bağlıdır).
> **Bağlantılı belgeler:** [PLAN.md](../PLAN.md) · [ARCHITECTURE.md](../ARCHITECTURE.md) · [SECURITY.md](../SECURITY.md)
>
> ⚠️ **Hukuki not:** Bu plan hukuki tavsiye değildir. Ticari elektronik ileti / bilgilendirme iletisi ayrımı, İYS ve ileti içeriği zorunlulukları "🔎 Doğrulanacak" olarak işaretlenmiştir; hukukçu veya resmi kaynakla (6563 sayılı Kanun, Ticari İletişim ve Ticari Elektronik İletiler Hakkında Yönetmelik, iys.org.tr) teyit edilmelidir.

---

## 1. Amaç ve kapsam

Tüm müşteri ve yönetici bildirimlerini **tek bir, kuyruk tabanlı, kanaldan bağımsız** altyapıda toplamak: markalı e-posta şablonları, SMS sağlayıcı soyutlaması, yönetici panel/e-posta bildirimleri, terk edilmiş sepet hatırlatması, gönderim kaydı ve izin (İYS) kontrolü.

**Kapsamda:**
- Laravel Notifications üzerine kurulu bildirim kataloğu (müşteri + admin).
- Markalı, temaya uyumlu, çok dilli e-posta şablonları; panelden düzenlenebilir konu/giriş metni.
- SMS: `SmsProvider` arayüzü + Netgsm, İleti Merkezi driver'ları + `log`/`null` driver.
- Yönetici bildirimleri: yeni sipariş, ödeme sorunları, düşük stok, yeni yorum, iletişim mesajı, kupon kötüye kullanımı — e-posta + Filament veritabanı bildirimi.
- Terk edilmiş sepet hatırlatma (izne bağlı).
- Her bildirim kuyrukta, `afterCommit`, yeniden deneme/backoff, gönderim kaydı (`notification_logs`).
- Müşteri bildirim tercihleri (kanal bazlı) ve pazarlama izinleriyle entegrasyon.

**Kapsam dışı:** Toplu pazarlama kampanyası gönderimi (bülten) — ileride/harici ESP; push bildirim / WhatsApp Business API (ileride driver olarak eklenebilir); İYS API entegrasyonunun kendisi (Faz 13 — bu faz yalnızca `ConsentChecker` arayüzünü çağırır).

---

## 2. Bildirim türleri ve izin sınıflandırması

> Temel ayrım: **İşlemsel/bilgilendirme iletileri** (sipariş, ödeme, kargo, şifre) ticari elektronik ileti izni gerektirmez; **tanıtım/pazarlama** iletileri İYS'de kayıtlı izin gerektirir. Ara durumlar 🔎 doğrulanacak.

| Kod | Alıcı | Kanal | Sınıf | Tetikleyici |
|---|---|---|---|---|
| `order.placed` | Müşteri | mail (+sms ops.) | İşlemsel | `OrderPlaced` |
| `order.payment_received` | Müşteri | mail | İşlemsel | `PaymentReceived` |
| `order.bank_transfer_pending` | Müşteri | mail | İşlemsel | Havale seçildi (IBAN bilgileri) |
| `order.shipped` | Müşteri | mail + sms | İşlemsel | `OrderShipped` (takip no) |
| `order.delivered` | Müşteri | mail | İşlemsel | `OrderDelivered` |
| `order.cancelled` | Müşteri | mail | İşlemsel | `OrderCancelled` |
| `order.refunded` | Müşteri | mail | İşlemsel | `RefundProcessed` |
| `order.return_status` | Müşteri | mail | İşlemsel | RMA durum değişimi |
| `order.contract_copy` | Müşteri | mail (PDF ek) | İşlemsel / **yasal** | Ön bilgilendirme + mesafeli sözleşme kalıcı veri saklayıcısı (Faz 13) 🔎 |
| `account.*` (doğrulama, sıfırlama, e-posta/şifre değişti, yeni cihaz, silme) | Müşteri | mail | Güvenlik | Faz 9 olayları |
| `stock.available` | Müşteri | mail | Talep edilen bilgilendirme 🔎 | Faz 9 stok alarmı |
| `review.request` | Müşteri | mail | **Ara durum** 🔎 — tanıtım içermezse bilgilendirme sayılabilir | Teslimden X gün sonra |
| `cart.abandoned` | Müşteri | mail | **Pazarlama kabul edilir** (öneri, ihtiyatlı) 🔎 | Terk edilmiş sepet job'ı |
| `coupon.personal` | Müşteri | mail/sms | Pazarlama | Faz 10 |
| `admin.order.new` | Admin | mail + database | — | `OrderPlaced` |
| `admin.payment.failed` / `admin.payment.mismatch` | Admin | mail + database | — | Faz 7 callback tutar uyuşmazlığı |
| `admin.stock.low` | Admin | mail (günlük özet) + database | — | `StockLow` |
| `admin.review.new` | Admin | database | — | Yeni yorum (moderasyon) |
| `admin.contact.new` | Admin | mail + database | — | Faz 11 |
| `admin.coupon.abuse` | Admin | mail + database | — | Faz 10 |
| `admin.bank_transfer.awaiting` | Admin | database | — | Havale onayı bekleyen |
| `admin.system.queue_failed` | Admin | mail | — | Horizon başarısız job eşiği |

---

## 3. Paketler

| Paket | Karar | Gerekçe |
|---|---|---|
| Laravel Notifications + Mail (çekirdek) | **Kullanılır** | Kanal soyutlaması, kuyruk, `afterCommit`, `via()` ile izin kontrolü |
| Filament Notifications (panel ile gelir) | **Kullanılır** | Admin için veritabanı bildirimleri, panel zil ikonu |
| `spatie/laravel-database-mail-templates` | **Kullanılmaz (öneri)** | Tam şablonun DB'de olması XSS/kırık şablon riski ve tema uyumunu zorlaştırır; bunun yerine **Blade şablon + DB'de düzenlenebilir metin blokları** (konu, başlık, giriş paragrafı) |
| Netgsm / İleti Merkezi resmi SDK'ları | **Kullanılmaz** | Basit HTTP API; Laravel `Http` istemcisi + kendi driver'ımız (bağımlılık azaltma, `Http::fake` ile test) |
| `laravel-notification-channels/*` SMS paketleri | **Kullanılmaz** | TR sağlayıcı paketleri bakımsız/dağınık; kendi `SmsChannel` 50 satır |
| `tijsverkoyen/css-to-inline-styles` (Laravel mail ile gelir) | Kullanılır | Markdown mail CSS inline |
| `spatie/browsershot` veya `barryvdh/laravel-dompdf` | Faz 8/13 kararı | Sözleşme/fatura PDF eki (bu faz yalnızca eki iliştirir) |
| SMTP / transaksiyonel e-posta servisi (Amazon SES, Postmark, Mailgun, Brevo) | **Seçim açık soru** | `.env` ile; teslim edilebilirlik ve bounce webhook'u için transaksiyonel servis önerilir. Yurt dışı sunucu → KVKK md. 9 aktarım değerlendirmesi 🔎 |

---

## 4. Veri modeli

```
notification_templates            (DB'de düzenlenebilir metin blokları — tam HTML değil)
  id, code (order.placed ...), channel (mail, sms), locale,
  subject (mail), heading, intro (markdown, sınırlı), outro, sms_body (≤ 2 SMS / 306 karakter hedefi),
  is_enabled (bool — kapatılabilir bildirimler için; güvenlik/yasal olanlar kapatılamaz),
  updated_by, timestamps
  unique(code, channel, locale)
  -- Yer tutucular beyaz listeli: {order_number}, {customer_first_name}, {tracking_url} ...

notification_logs
  id, notification_code, channel, notifiable_type, notifiable_id (nullable — misafir için null),
  recipient_hash (sha256 e-posta/telefon + pepper; düz adres SAKLANMAZ),
  recipient_masked (ör. "a***@g***.com", "+90 5** *** **12"),
  related_type/related_id (Order vb.), status (queued, sent, failed, skipped_no_consent,
  skipped_disabled, bounced, complained), provider, provider_message_id,
  error (kısaltılmış, PII'siz), attempts, sent_at, created_at
  index: (related_type, related_id), notification_code, created_at
  -- saklama: 1 yıl (🔎 ticari ileti ispatı için İYS/hukukçu ile süre doğrulanacak), sonra job ile silinir

notification_preferences          (müşteri — işlemsel bildirimler için kanal tercihi)
  id, customer_id, notification_code (veya grup: order_updates), channel, enabled, timestamps
  -- Pazarlama izinleri BURADA DEĞİL → Faz 13 consent_records / İYS

sms_messages (opsiyonel; notification_logs yeterliyse birleştirilir)
  id, provider, to_hash, header (başlık/originator), segments, status, provider_message_id,
  cost_units (nullable), delivered_at, created_at

abandoned_cart_reminders
  id, cart_id, customer_id (nullable), email_hash, step (1, 2), scheduled_for, sent_at,
  recovered_order_id (nullable), recovery_token_hash, created_at
  unique(cart_id, step)

email_suppressions                (bounce/complaint — tekrar gönderimi engeller)
  id, email_hash, reason (hard_bounce, complaint, manual), source, created_at

MailSettings'e eklenecekler:
  reply_to_address, footer_text (translatable), brand_color (tema ayarından varsayılan),
  logo_path (GeneralSettings'ten varsayılan), admin_low_stock_digest_time ("08:30"),
  bcc_order_emails (list, opsiyonel — KVKK açısından minimize 🔎)

SmsSettings (yeni grup `sms`):
  driver (null, log, netgsm, iletimerkezi), sender_header (İYS/BTK onaylı başlık),
  enabled_codes (list), quiet_hours_start/end (pazarlama için), test_mode
  -- API kullanıcı adı/şifre: .env (gizli anahtar) veya şifreli ayar (SECURITY.md)

NotificationSettings (yeni grup `notifications`):
  abandoned_cart_enabled, abandoned_cart_delay_minutes (öneri 60), 
  abandoned_cart_second_delay_hours (öneri 24), abandoned_cart_min_amount,
  review_request_enabled, review_request_delay_days (öneri 7)
```

---

## 5. Mimari tasarım

### 5.1 Katmanlar
```
Domain Event (OrderPlaced, OrderShipped …)
   └─ Listener (ShouldQueue? hayır — hafif)  → SendOrderNotificationsAction
          └─ Notification sınıfı (ShouldQueue, afterCommit)
                 ├─ via(): NotificationRouter → [mail, sms, database] 
                 │        (şablon etkin mi? müşteri tercihi? izin gerekli mi → ConsentChecker? suppression?)
                 ├─ toMail():  BrandedMailMessage (tema renkleri, logo, footer, dil)
                 ├─ toSms():   SmsMessage (sms_body + yer tutucu, karakter/segment kontrolü)
                 └─ toDatabase()/toFilament(): admin paneli
          └─ NotificationLogger (NotificationSending / NotificationSent / NotificationFailed event'leri)
```

- **Tüm bildirimler `ShouldQueue`** + `afterCommit = true` (transaction geri alınırsa e-posta gitmez). Kuyruk adları: `notifications-critical` (şifre sıfırlama, doğrulama, sipariş onayı), `notifications` (diğer), `notifications-marketing` (terk edilmiş sepet) — Horizon'da ayrı süreç ve öncelik.
- `$tries = 5`, `backoff = [10, 60, 300, 900]`, `retryUntil` 24 saat; kalıcı hata (geçersiz adres) `failed` + suppression.
- **Dil:** `HasLocalePreference` (`Customer::preferredLocale()`), misafir siparişte `order.locale`.
- **Marka:** `BrandedMailMessage` → `resources/views/vendor/mail` yerine tema-bilinçli `mail::` bileşenleri: `themes/{aktif}/views/mail/` varsa onu, yoksa çekirdek varsayılanı kullanır (THEMES.md görünüm arama sırası). Renk/logo `Store` + tema ayarlarından; e-posta istemcileri CSS değişkeni desteklemediği için **inline renk** üretilir.
- **Kalıcılık/yasal ekler:** Sipariş onay e-postasına Faz 13 ön bilgilendirme formu + mesafeli satış sözleşmesi (sipariş anında kaydedilmiş sürüm) PDF/HTML olarak eklenir 🔎.

### 5.2 SMS sağlayıcı arayüzü
```php
namespace App\Domain\Notification\Sms\Contracts;

interface SmsProvider
{
    /** @throws SmsSendException */
    public function send(SmsMessage $message): SmsResult;   // to (E.164), body, header, type (otp|info|marketing)
    public function balance(): ?int;                        // opsiyonel
    public function name(): string;
}
```
- Driver'lar: `NetgsmProvider`, `IletiMerkeziProvider`, `LogProvider` (geliştirme), `NullProvider`. `SmsManager extends Illuminate\Support\Manager` → `config/sms.php` + `SmsSettings::driver`. Siteler `sites/{code}/bootstrap.php` ile yeni driver ekleyebilir.
- `SmsChannel` (Laravel custom channel) `toSms()` çağırır; telefon `routeNotificationForSms()` → E.164 normalize (`+905xxxxxxxxx`).
- **Mesaj tipi** sağlayıcıya iletilir: pazarlama SMS'leri sağlayıcı tarafında da İYS filtresinden geçirilir (Netgsm/İleti Merkezi İYS entegre gönderim seçenekleri sunar 🔎 sağlayıcı belgeleriyle doğrulanacak).
- Türkçe karakter: GSM 7-bit dışı karakterler segment sayısını artırır → `SmsMessage::segments()` hesabı; panelde uyarı; opsiyonel "Türkçe karakterleri sadeleştir".
- Gönderici başlığı (originator) sağlayıcıda onaylı olmalı.

### 5.3 İzin (consent) kontrolü
- `ConsentChecker` arayüzü (Faz 13 uygular): `canSendMarketing(Notifiable|string $recipient, Channel $channel): bool`. Faz 13 hazır değilse varsayılan implementasyon **her zaman false** döner (güvenli varsayılan).
- Pazarlama sınıfındaki bildirimlerde `via()` izni kontrol eder; izin yoksa kanal düşer ve `skipped_no_consent` loglanır.
- Pazarlama e-postalarında zorunlu öğeler (🔎 Yönetmelikle doğrulanacak): gönderen tanıtıcı bilgileri (unvan, MERSİS/vergi no, adres), **kolay ve ücretsiz ret (opt-out) yolu**, `List-Unsubscribe` + `List-Unsubscribe-Post: List-Unsubscribe=One-Click` başlıkları; ret talebinin İYS'ye iletilmesi ve yasal süre içinde (3 iş günü 🔎) işlenmesi.
- SMS pazarlama iletilerinde ret yöntemi (ör. "RET yazıp XXXX'e gönderin" — İYS'nin sağladığı ret kanalı) metne eklenir 🔎.
- Sessiz saatler: pazarlama SMS'i gece gönderilmez (ayar; yasal zorunluluk değil, en iyi uygulama).

### 5.4 Terk edilmiş sepet
- Faz 6 `carts` tablosunda `last_activity_at`, `email` (giriş yapmış müşteri veya checkout'ta e-posta girmiş misafir), `abandoned_at`.
- `DetectAbandonedCartsJob` (her 15 dk): `last_activity_at < now - delay`, sepet boş değil, tutar ≥ min, sipariş oluşmamış, **pazarlama izni var** (`ConsentChecker`), daha önce o adım gönderilmemiş, alıcı suppression listesinde değil.
- E-posta: sepet özeti (güncel fiyatlarla, stok durumuyla), **imzalı geri dönüş bağlantısı** (`recovery_token`, 7 gün, sepeti yükler ama oturum açmaz — hesap ele geçirme önlemi), ret bağlantısı.
- En fazla 2 hatırlatma; sipariş verilince kalan adımlar iptal; `recovered_order_id` ile dönüşüm ölçümü.
- Misafirin checkout'ta girdiği e-posta **izin değildir**; izin kutusu işaretlenmediyse hatırlatma gitmez (ihtiyatlı yorum 🔎).

### 5.5 Admin bildirimleri
- Alıcılar: `MailSettings::admin_notification_emails` (e-posta) + `Permissions` bazlı panel kullanıcıları (database). Örn. `admin.order.new` → `ViewOrders` yetkisi olan kullanıcılar.
- Düşük stok: anlık değil **günlük özet** (bildirim yorgunluğunu önlemek için) + kritik (stok 0) anlık seçeneği.
- Gürültü kontrolü: aynı kod + aynı ilişkili kayıt için 10 dk içinde tekrar gönderilmez (`RateLimiter` anahtarı).

### 5.6 Teslim edilebilirlik
- SPF/DKIM/DMARC Faz 18; bu fazda From adresi `MailSettings::from_address` (alan adıyla uyumlu), müşteri adresi asla From olmaz.
- Bounce/complaint webhook'u (seçilen servis destekliyorsa) → `email_suppressions`; imza doğrulamalı rota.
- Her e-postanın düz metin alternatifi.

### 5.7 Kampanya kural motoru ile etkileşim (Faz 10)
- Sipariş e-postalarındaki indirim satırları **yeniden hesaplanmaz**; sipariş anı kopyası `order_adjustments` (etiket, kupon kodu, tutar) aynen gösterilir.
- Terk edilmiş sepet e-postasındaki tutarlar gönderim anında `CalculatePromotionsAction` ile hesaplanır (fiyat/kampanya değişmiş olabilir); e-postada "fiyatlar değişebilir" notu. Hatırlatmaya otomatik kupon eklemek isteğe bağlı (`abandoned_cart_coupon_promotion_id`) — kişiye özel, tek kullanımlık kod `GenerateCouponBatchAction` ile üretilir; pazarlama iletisi olduğundan izin kontrolü zaten uygulanır.
- `PersonalCouponNotification`: kod e-postada düz metin gösterilir ama loglanmaz (`notification_logs`'ta yalnızca `coupon_id`).
- `CouponAbuseDetectedAdminNotice` Faz 10 rate limiter'ından gelir; dedupe kuralı (§5.5) uygulanır.

---

## 6. Dosya listesi

### Domain — `app/Domain/Notification/` (yeni domain klasörü; ARCHITECTURE.md'ye eklenecek)
```
Models/NotificationTemplate.php, NotificationLog.php, NotificationPreference.php,
       AbandonedCartReminder.php, EmailSuppression.php
Enums/NotificationCode.php (§2 tablosu tek kaynak: sınıf, kanal varsayılanları, kapatılabilir mi, izin gerekir mi),
      NotificationClass.php (transactional, security, legal, marketing, admin),
      NotificationStatus.php, SmsType.php
Contracts/ConsentChecker.php (Faz 13 implement eder), DenyAllConsentChecker.php (varsayılan)
Support/NotificationRouter.php          (via() kararı)
Support/TemplateRenderer.php            (beyaz liste yer tutucu, escape)
Support/BrandedMailMessage.php
Support/RecipientMasker.php, RecipientHasher.php
Sms/Contracts/SmsProvider.php, Sms/SmsManager.php, Sms/SmsMessage.php, Sms/SmsResult.php,
Sms/Channels/SmsChannel.php, Sms/Providers/{Netgsm,IletiMerkezi,Log,Null}Provider.php,
Sms/Exceptions/SmsSendException.php, Sms/PhoneNumber.php (E.164 value object)
Actions/SendOrderNotificationsAction.php
Actions/NotifyAdminsAction.php
Actions/DetectAbandonedCartsAction.php, SendAbandonedCartReminderAction.php, RestoreCartFromReminderAction.php
Actions/UpdateNotificationPreferencesAction.php
Actions/UpdateNotificationTemplateAction.php (yer tutucu doğrulama)
Actions/SendTestNotificationAction.php  (panelden test gönderimi — yalnızca kendi adresine)
Actions/RecordEmailBounceAction.php
Listeners/LogNotificationSending.php, LogNotificationSent.php, LogNotificationFailed.php
Listeners/SendOrderPlacedNotifications.php, SendOrderShippedNotifications.php, ... (domain olayı başına)
Listeners/NotifyAdminsOfNewOrder.php, NotifyAdminsOfLowStock.php, ...
Jobs/DetectAbandonedCartsJob.php, SendLowStockDigestJob.php, SendReviewRequestsJob.php,
     PurgeNotificationLogsJob.php
```

### Notifications — `app/Notifications/` (veya domain altında, alana göre)
```
Order/OrderPlacedNotification.php, PaymentReceivedNotification.php, BankTransferPendingNotification.php,
      OrderShippedNotification.php, OrderDeliveredNotification.php, OrderCancelledNotification.php,
      RefundProcessedNotification.php, ReturnStatusChangedNotification.php
Customer/* (Faz 9'da oluşturulanlar markalı şablona taşınır)
Marketing/AbandonedCartReminderNotification.php, ReviewRequestNotification.php, PersonalCouponNotification.php
Admin/NewOrderAdminNotification.php, PaymentIssueAdminNotification.php, LowStockDigestNotification.php,
      NewReviewAdminNotification.php, BankTransferAwaitingAdminNotification.php, QueueFailureAdminNotification.php
Concerns/QueuedNotification.php (ortak trait: kuyruk adı, tries, backoff, afterCommit, locale)
```

### Görünümler
```
resources/views/mail/layouts/branded.blade.php        (çekirdek varsayılan)
resources/views/mail/components/{button,order-summary,address,tracking,legal-footer}.blade.php
resources/views/mail/order/*.blade.php, mail/customer/*.blade.php, mail/marketing/*.blade.php
themes/zarif/views/mail/layouts/branded.blade.php      (tema ezmesi örneği)
```

### HTTP
```
Controllers/Notification/CartRecoveryController.php     (imzalı, rate limit)
Controllers/Notification/UnsubscribeController.php       (GET onay sayfası + POST one-click)
Controllers/Webhooks/MailProviderWebhookController.php   (imza doğrulamalı bounce/complaint)
Controllers/Webhooks/SmsDeliveryReportController.php     (opsiyonel, imza/IP doğrulamalı)
```

### Livewire
```
app/Livewire/Account/NotificationPreferences.php (Faz 9 Hesabım altında; pazarlama izinleri Faz 13 bileşenine bağlantı)
```

### Filament
```
NotificationTemplateResource.php   (kod/kanal/dil; yer tutucu yardımı; önizleme; test gönder)
NotificationLogResource.php        (salt okunur; filtre: kod, durum, tarih; alıcı maskeli; yeniden dene aksiyonu)
EmailSuppressionResource.php
Pages/SmsSettingsPage.php          (driver, başlık, bakiye görüntüleme, test SMS)
Pages/NotificationSettingsPage.php
Widgets/AbandonedCartRecoveryWidget.php (gönderilen / geri kazanılan / ciro)
```
Panel veritabanı bildirimleri: Filament `databaseNotifications()` + polling (30 sn) veya Reverb/broadcast (ileride).

### Yapılandırma
```
config/sms.php
config/notifications.php (kuyruk adları, backoff)
config/horizon.php (notifications-critical / notifications / notifications-marketing süreçleri)
routes/console.php (DetectAbandonedCartsJob 15 dk, SendLowStockDigestJob günlük, SendReviewRequestsJob günlük,
                    PurgeNotificationLogsJob haftalık)
```

---

## 7. Sıralı uygulama adımları

### 7.1 Altyapı
- [ ] `NotificationCode` enum'u (§2 tablosu) — tek kaynak
- [ ] Migration'lar: `notification_templates`, `notification_logs`, `notification_preferences`, `abandoned_cart_reminders`, `email_suppressions`; Filament `notifications` tablosu (`php artisan make:notifications-table`)
- [ ] Settings: `MailSettings` genişletme, `SmsSettings`, `NotificationSettings` + settings migration
- [ ] `QueuedNotification` trait; Horizon kuyruk süreçleri
- [ ] `NotificationLogger` dinleyicileri (`NotificationSending/Sent/Failed`), `RecipientHasher`, `RecipientMasker`
- [ ] `ConsentChecker` arayüzü + `DenyAllConsentChecker` bağlaması

### 7.2 E-posta şablonları
- [ ] `branded` layout + bileşenler (sipariş özeti tablosu: `Money::format()`, KDV satırı, indirim satırları — Faz 10 `order_adjustments`)
- [ ] Tema ezme mekanizması (`themes/{aktif}/views/mail` önceliği)
- [ ] `TemplateRenderer` + varsayılan TR metinleri seeder (`notification_templates`)
- [ ] Faz 9 hesap bildirimlerini markalı şablona taşı
- [ ] Düz metin alternatifleri

### 7.3 Sipariş bildirimleri
- [ ] Sipariş olayları dinleyicileri → `SendOrderNotificationsAction`
- [ ] `OrderPlaced` + ön bilgilendirme/sözleşme eki (Faz 13 belgesi hazır olduğunda)
- [ ] Havale bekleyen (IBAN, açıklama: sipariş no), ödeme alındı, kargoya verildi (takip linki), teslim, iptal, iade, RMA
- [ ] Misafir siparişlerde imzalı sipariş takip bağlantısı (Faz 9)

### 7.4 SMS
- [ ] `SmsProvider`, `SmsManager`, `SmsChannel`, `PhoneNumber`, `SmsMessage::segments()`
- [ ] `LogProvider`, `NullProvider`; `NetgsmProvider`, `IletiMerkeziProvider` (sağlayıcı API belgelerine göre — `Http::fake` testleri)
- [ ] `OrderShipped` SMS'i (ayarla açılır)
- [ ] `SmsSettingsPage` + test SMS (yalnızca admin'in kendi numarasına, rate limit)

### 7.5 Admin bildirimleri
- [ ] Filament database notifications etkinleştir
- [ ] Yeni sipariş, ödeme sorunu, havale bekleyen, yeni yorum, iletişim, kupon kötüye kullanımı, kuyruk hatası
- [ ] Düşük stok günlük özet job'ı
- [ ] Tekrar bastırma (dedupe) kuralı

### 7.6 Terk edilmiş sepet
- [ ] Faz 6 sepet alanlarını doğrula (`last_activity_at`, `email`)
- [ ] `DetectAbandonedCartsJob` + izin kontrolü + suppression
- [ ] Hatırlatma e-postası + `CartRecoveryController` (imzalı token, oturum açmadan sepet yükleme)
- [ ] Sipariş verilince kalan adımları iptal eden dinleyici
- [ ] `AbandonedCartRecoveryWidget`

### 7.7 Tercihler, ret ve suppression
- [ ] `NotificationPreferences` Livewire (işlemsel kanal tercihleri; güvenlik/yasal kapatılamaz)
- [ ] `UnsubscribeController` (one-click POST, CSRF istisnası + imzalı token) → Faz 13 rıza geri çekme olayı
- [ ] `List-Unsubscribe` başlıkları (yalnızca pazarlama e-postalarında)
- [ ] Mail servis webhook'u → `email_suppressions`

### 7.8 Panel
- [ ] `NotificationTemplateResource` (önizleme + test gönder), `NotificationLogResource`, `EmailSuppressionResource`, `NotificationSettingsPage`

### 7.9 Kapanış
- [ ] Pest testleri, Pint, Larastan
- [ ] Gmail/Outlook/Apple Mail'de görsel kontrol (Mailpit/Mailtrap; Litmus opsiyonel), karanlık mod
- [ ] Güvenlik incelemesi
- [ ] ARCHITECTURE.md (Notification domain'i), SECURITY.md (loglama ve PII), DECISIONS.md (şablon stratejisi, SMS driver), CHANGELOG, PLAN

---

## 8. Pest test planı

**Unit**
- `NotificationRouter`: işlemsel → izinden bağımsız; pazarlama + izin yok → kanal yok; şablon `is_enabled=false` → kapatılabilir kod düşer, güvenlik kodu düşmez; suppression → mail düşer.
- `TemplateRenderer`: beyaz liste dışı yer tutucu reddi; `{customer_first_name}` içindeki `<script>` escape; eksik değişkende boş string değil hata (kayıt anında doğrulama).
- `PhoneNumber`: `0532 123 45 67`, `5321234567`, `+90 532…` → `+905321234567`; geçersiz numara exception.
- `SmsMessage::segments()`: 160 GSM karakter = 1, Türkçe `ş` içeren 71 karakter = 2 (UCS-2 70 sınırı).
- `RecipientMasker`, `RecipientHasher` (pepper'lı, deterministik).

**Feature**
- `OrderPlaced` → müşteri + admin bildirimleri **kuyruğa** alınır (`Notification::fake`, `Queue::fake`); transaction rollback'te hiçbiri gönderilmez (`afterCommit`).
- Sipariş e-postası içeriği: sipariş no, satırlar, indirim, KDV, toplam (`Money` biçimi `₺1.299,90`), adres; misafir için imzalı takip linki.
- Dil: `en` tercihli müşteri İngilizce şablon alır (çeviri yoksa TR'ye düşer).
- Tema ezmesi: `zarif` aktifken tema layout'u kullanılır.
- SMS: `Http::fake` ile Netgsm/İleti Merkezi istek gövdesi ve başarı/hata yanıtlarının `SmsResult`'a çevrimi; hata → `SmsSendException` → yeniden deneme; kimlik bilgileri loglara düşmez.
- Log: başarılı gönderim `sent`; başarısız `failed` + kısaltılmış hata; log satırında düz e-posta/telefon yok.
- Terk edilmiş sepet: izinsiz müşteriye gitmez (`skipped_no_consent`); izinli müşteriye 60 dk sonra 1., 24 saat sonra 2. hatırlatma; sipariş verilince 2. gitmez; recovery bağlantısı sepeti yükler ama **giriş yaptırmaz**; süresi dolmuş/oynanmış token 403.
- Unsubscribe: one-click POST pazarlama iznini geri çeker (Faz 13 olayı), GET onay sayfası; geçersiz token 403.
- Admin: `ViewOrders` yetkisi olmayan panel kullanıcısı yeni sipariş database bildirimi almaz; dedupe 10 dk.
- Düşük stok özeti: gün içinde birden çok `StockLow` → tek e-posta.
- Webhook: imzasız bounce isteği 401; geçerli hard bounce → suppression → sonraki işlemsel olmayan e-posta gitmez (işlemsel için politika açık soru).
- Panel test gönderimi yalnızca oturumdaki admin'in adresine gider (başka adres girilemez).

---

## 9. Güvenlik notları

- **PII loglama:** `notification_logs` alıcıyı hash + maske ile tutar; Laravel mail log driver'ı canlıda kapalı; SMS sağlayıcı hata yanıtları loglanmadan önce kimlik bilgisi/telefon temizlenir (SECURITY.md "kişisel veri ve token loglanmaz").
- **Hesap ele geçirme:** Terk edilmiş sepet ve sipariş takip bağlantıları **oturum açmaz**; yalnızca ilgili kaynağa sınırlı, süreli, imzalı erişim verir. Şifre sıfırlama/doğrulama bağlantıları `notifications-critical` kuyruğunda, kısa ömürlü.
- **E-posta enjeksiyonu:** Konu/başlık değerlerinde CR/LF temizliği (Symfony Mailer zaten korur; şablon değişkenleri yine de normalize edilir). Müşteri adı gibi değerler HTML'de escape'li.
- **Şablon güvenliği:** Panelden yalnızca metin blokları düzenlenir (Blade derlenmez) → sunucu tarafı şablon enjeksiyonu (SSTI) yok. Markdown sınırlı (bağlantı, kalın, liste); bağlantılar `https` zorunlu.
- **Webhook'lar:** İmza doğrulama + zaman damgası tolerans + idempotency (provider_message_id).
- **SMS pompalama (SMS pumping / toll fraud):** Kullanıcı tetiklemeli SMS (ileride OTP) için numara başı/IP başı rate limit, yalnızca `+90` (ayar), günlük SMS bütçe sınırı + admin uyarısı.
- **Spam relay:** Panelden "test gönder" yalnızca oturumdaki kullanıcının kendi adresine/numarasına.
- **IDOR:** Unsubscribe/recovery token'ları tahmin edilemez (32 bayt), DB'de hash'li; URL'de e-posta/telefon **yer almaz** (gizlilik kuralı).
- **Gizli anahtarlar:** SMS/mail servis anahtarları `.env` veya şifreli ayar; panelde maskeli.

---

## 10. Kabul kriterleri

- [ ] §2 tablosundaki tüm müşteri ve admin bildirimleri tetikleniyor, kuyruktan gidiyor, `afterCommit` ile tutarlı.
- [ ] E-postalar markalı (logo, renk, footer), iki temada da doğru görünüyor, düz metin alternatifi var, TR (ve hazırsa EN) dilinde.
- [ ] Yönetici panelden bildirim konu/metinlerini düzenleyip önizleyebiliyor ve kendine test gönderebiliyor.
- [ ] SMS sağlayıcısı ayarlardan seçilebiliyor; Netgsm ve İleti Merkezi driver'ları `Http::fake` testleriyle doğrulanmış; geliştirmede `log` driver'ı.
- [ ] Yeni sipariş, ödeme sorunu, düşük stok (özet) ve yeni yorum admin'e e-posta + panel bildirimi olarak ulaşıyor.
- [ ] Terk edilmiş sepet hatırlatması yalnızca izinli alıcılara, en fazla 2 kez gidiyor; geri kazanım ölçülüyor.
- [ ] Pazarlama iletilerinde tek tık ret çalışıyor ve Faz 13 rıza kaydına yansıyor.
- [ ] Gönderim kaydında düz kişisel veri yok; başarısız gönderimler panelden görülüp yeniden denenebiliyor.
- [ ] `composer check` temiz; güvenlik incelemesi bulguları kapatılmış.

---

## 11. Açık sorular

1. Transaksiyonel e-posta servisi hangisi (SES, Postmark, Mailgun, Brevo, yerli bir sağlayıcı)? Yurt dışı servis için KVKK md. 9 kapsamında standart sözleşme/bildirim gerekir mi 🔎?
2. İlk SMS sağlayıcısı Netgsm mi İleti Merkezi mi? Onaylı gönderici başlığı hazır mı?
3. Hangi işlemsel olaylar SMS de göndersin (kargoya verildi önerilir; sipariş alındı opsiyonel — maliyet)?
4. Terk edilmiş sepet hatırlatması **pazarlama** sayılıp İYS iznine bağlansın mı (öneri: evet, ihtiyatlı)? Hukukçu görüşü 🔎.
5. Yorum isteme e-postası bilgilendirme mi pazarlama mı? (Öneri: tanıtım içermeyen sade metinle bilgilendirme; yine de izinli alıcılara sınırlamak daha güvenli 🔎.)
6. Hard bounce eden adrese işlemsel e-postalar (sipariş onayı) yine denensin mi?
7. Admin panel bildirimleri için gerçek zamanlı yayın (Laravel Reverb) gerekli mi, polling yeterli mi?
8. Sipariş e-postalarına sözleşme PDF eki mi, yoksa e-posta gövdesinde tam metin + hesaptan erişim mi? (Kalıcı veri saklayıcısı tanımı 🔎.)
9. `notification_logs` saklama süresi (ispat yükü ile minimizasyon dengesi) 🔎.
