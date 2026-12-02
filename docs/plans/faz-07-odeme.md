# Faz 7 — Ödeme Entegrasyonları: Uygulama Planı

> Üst plan: [PLAN.md](../PLAN.md) → Faz 7 · Önceki: [faz-06-sepet-checkout.md](faz-06-sepet-checkout.md) · Sonraki: [faz-08-siparis.md](faz-08-siparis.md)
> Güvenlik: [SECURITY.md](../SECURITY.md) · Karar: K-007 (driver deseni; iyzico + PayTR)

> ⚠️ **Sağlayıcı API ayrıntıları hakkında:** Bu belge akışları ve sorumlulukları tanımlar. Endpoint adresleri, alan adları, hash/imza formülleri, para birimi ve tutar biçimleri, IP listeleri ve hata kodları **uygulamaya başlamadan önce resmi dokümandan doğrulanacak** ve driver içinde sabitlenecektir. Bu belgede "**(doğrulanacak)**" işaretli her şey bilinçli olarak kesinleştirilmemiştir.

---

## 1. Amaç ve kapsam

Faz 6'da oluşturulan `pending_payment` siparişinin ödemesini almak, sonucu güvenle doğrulamak ve iade etmek:

- `PaymentGateway` arayüzü + `PaymentManager` (Laravel `Manager` deseni) — yeni sağlayıcı eklemek tek sınıf + kayıt.
- **iyzico** — barındırılan ödeme formu (Checkout Form / ödeme sayfası) ile 3D Secure ve taksit.
- **PayTR** — iFrame API ile 3D Secure ve taksit.
- **Havale/EFT** — banka hesapları ayarlardan; müşteri bildirimi; admin manuel onayı.
- **Kapıda ödeme** — ek ücret, tutar ve kargo yöntemi kısıtları.
- Callback/webhook doğrulama (imza + tutar + sipariş eşleşmesi + idempotency), çift ödeme önleme, geç ödeme ele alma.
- İade (tam/kısmi) ve aynı gün iptal (void), mutabakat (reconciliation) işi.
- Ödeme loglama (maskeleme ile; kart verisi **asla** saklanmaz), test/canlı mod.

**Kapsam dışı:** Doğrudan API ile kart formunun bizim sayfamızda olduğu entegrasyon (PCI kapsamını SAQ A'dan SAQ A-EP/D'ye büyütür — bkz. §2), kayıtlı kart / tek tıkla ödeme, yurt dışı kartlarda döviz (ileride), pazaryeri/alt üye işyeri.

---

## 2. Önerilen kararlar (DECISIONS.md'ye)

| No | Karar | Gerekçe |
|---|---|---|
| K-0xx | Kartlı ödemede **yalnızca sağlayıcının barındırdığı form/iFrame** kullanılır; kart numarası, SKT, CVV hiçbir zaman sunucumuzdan veya sayfamızdaki bir input'tan geçmez. | PCI DSS kapsamını en aza indirir (SAQ A hedefi — QSA/sağlayıcı ile **doğrulanacak**). SECURITY.md "kart verisi asla bize gelmez" kuralı. |
| K-0xx | **3D Secure zorunlu**; 3D'siz (non-3D) ödeme seçeneği açılmaz. | Dolandırıcılık ve itiraz (chargeback) riski. |
| K-0xx | Ödemenin **tek doğruluk kaynağı sunucudan sağlayıcıya yapılan doğrulama**dır (iyzico: token ile sonuç sorgulama; PayTR: imzalı sunucu-sunucu bildirimi). Tarayıcı yönlendirmesi (başarılı/başarısız sayfası) siparişi asla "ödendi" yapmaz. | Yönlendirme parametreleri taklit edilebilir. |
| K-0xx | Her ödeme denemesi ayrı `payments` satırıdır; bir siparişte **en fazla bir** başarılı deneme DB kısıtıyla garanti edilir. | Çift ödeme önleme. |
| K-0xx | Ödeme sağlayıcı anahtarları `PaymentSettings` içinde **şifreli** (spatie settings `encrypted()`), test ve canlı anahtar setleri ayrı alanlarda. | SECURITY.md; mod değiştirmek anahtarları ezmez. |
| K-0xx | SDK kullanımı: resmi SDK'lar (ör. iyzico'nun PHP SDK'sı) **bakım durumu ve PHP 8.6 uyumluluğu doğrulandıktan sonra** tercih edilir; uygun değilse Laravel `Http` istemcisiyle ince bir istemci yazılır. Her iki durumda driver arayüzü değişmez. | Bağımlılık riski vs. imza/biçim hatası riski. |

---

## 3. Veri modeli

Para kolonları `unsignedBigInteger` kuruş, `currency char(3)`.

**`payments`** — her ödeme denemesi
| Kolon | Tip | Not |
|---|---|---|
| id | bigint PK | |
| uuid | uuid unique | Dış dünyaya gösterilen kimlik |
| order_id | FK → orders, restrictOnDelete | index |
| gateway | string(32) | `iyzico`, `paytr`, `bank_transfer`, `cash_on_delivery`, `fake` |
| method | string(32) | `PaymentMethod`: `card`, `bank_transfer`, `cash_on_delivery` |
| status | string(24) | `PaymentAttemptStatus` (§3.1) · index(status, created_at) |
| reference | string(64) unique | **Sağlayıcıya gönderilen bizim referansımız** (sipariş no değil — bkz. §6.1) |
| provider_payment_id | string(128) nullable | Sağlayıcının ödeme kimliği · index(gateway, provider_payment_id) |
| provider_token | string(255) nullable, encrypted | Oturum/form token'ı (iyzico CF token, PayTR iframe token) |
| amount | unsignedBigInteger | Siparişten beklenen tutar (`orders.grand_total`) |
| paid_amount | unsignedBigInteger nullable | Sağlayıcının bildirdiği tahsil edilen tutar (vade farkı dahil olabilir) |
| installment_fee | unsignedBigInteger default 0 | paid_amount − amount (≥ 0) |
| refunded_amount | unsignedBigInteger default 0 | Kümülatif |
| currency | char(3) | |
| installment_count | unsignedTinyInteger default 1 | |
| card_association | string(32) nullable | VISA/MASTER_CARD/TROY… (sağlayıcı yanıtından) |
| card_family | string(64) nullable | Bonus, World, Axess… |
| card_last_four | char(4) nullable | Yalnızca son 4 hane; **tam/ilk 6 hane saklanmaz** |
| three_ds_status | string(32) nullable | Sağlayıcı yanıtındaki 3D sonucu (alan adı **doğrulanacak**) |
| failure_code | string(64) nullable | |
| failure_message | string(500) nullable | Müşteriye gösterilebilir, kişisel veri içermez |
| succeeded_order_id | unsignedBigInteger nullable **unique** | Yalnızca `succeeded` olduğunda `order_id` ile doldurulur → bir siparişte ikinci başarılı ödeme DB tarafından reddedilir (MySQL unique birden çok NULL'a izin verir) |
| is_test | boolean | Deneme test modunda mı yapıldı |
| expires_at | timestamp nullable | Formun/oturumun geçerlilik sonu |
| succeeded_at, failed_at | timestamp nullable | |
| meta | json nullable | Maskelenmiş ek veri |

**`payment_transactions`** — sağlayıcıyla her etkileşimin denetim kaydı
| Kolon | Tip | Not |
|---|---|---|
| payment_id | FK → payments, cascadeOnDelete | index |
| type | string(24) | `initiate`, `callback`, `verify`, `refund`, `void`, `notification` |
| status | string(16) | `success`, `failure`, `error`, `unknown` |
| amount | unsignedBigInteger nullable | |
| request_payload | json nullable | **`PaymentPayloadRedactor` ile maskelenmiş** |
| response_payload | json nullable | Maskelenmiş |
| http_status | unsignedSmallInteger nullable | |
| duration_ms | unsignedInteger nullable | |
| error_message | string(1000) nullable | |
| created_at | timestamp | (updated_at yok, salt ekleme) |

**`payment_callbacks`** — gelen bildirim kutusu (inbox) ve idempotency
| Kolon | Tip | Not |
|---|---|---|
| gateway | string(32) | |
| idempotency_key | char(64) | SHA-256(gateway + sağlayıcı benzersiz alanları; ör. referans + durum + tutar) · **unique(gateway, idempotency_key)** |
| payment_id | FK nullable → payments | |
| channel | string(16) | `browser_return` \| `server_notification` |
| payload | text, **encrypted** | Ham gövde (maskelenmiş); hata ayıklama ve itiraz için |
| signature_valid | boolean | |
| processing_status | string(16) | `received`, `processed`, `ignored_duplicate`, `rejected`, `failed` |
| result_note | string(500) nullable | |
| ip_address | string(45) | |
| processed_at | timestamp nullable | |

**`refunds`**
| Kolon | Tip | Not |
|---|---|---|
| uuid | uuid unique | Sağlayıcıya idempotency/conversation kimliği olarak gönderilir |
| payment_id | FK → payments, restrictOnDelete | |
| order_id | FK → orders | index |
| amount | unsignedBigInteger | |
| type | string(16) | `void` (aynı gün iptal) \| `refund` |
| status | string(16) | `pending`, `succeeded`, `failed`, `unknown` (zaman aşımı — mutabakat bekler) |
| reason | string(500) | |
| items | json nullable | `[{order_item_id, quantity, amount}]` kısmi iade satırları |
| provider_refund_id | string(128) nullable | |
| requested_by | FK nullable → users | |
| completed_at | timestamp nullable | |

**`bank_accounts`**
| Kolon | Tip | Not |
|---|---|---|
| bank_name | string(100) | |
| account_holder | string(200) | |
| iban | string(34) | TR IBAN doğrulaması (mod-97), boşluksuz saklanır, gruplu gösterilir |
| branch | string(100) nullable | |
| currency | char(3) | |
| is_active, sort_order | | |

**`bank_transfer_notices`** — müşterinin "ödemeyi yaptım" bildirimi
| Kolon | Tip | Not |
|---|---|---|
| order_id | FK → orders | index |
| bank_account_id | FK → bank_accounts | |
| sender_name | string(200) | |
| amount | unsignedBigInteger | Müşterinin beyanı (yalnızca bilgi) |
| transferred_at | date | |
| note | string(500) nullable | |
| status | string(16) | `pending`, `confirmed`, `rejected` |
| reviewed_by | FK nullable → users, reviewed_at timestamp nullable | |

**`orders`** tablosuna (Faz 6 şemasında zaten var) bu fazda anlam kazanan kolonlar: `payment_status`, `payment_method`, `payment_fee_total`, `paid_at`.

### 3.1 Enum'lar
- `PaymentMethod`: `card`, `bank_transfer`, `cash_on_delivery`.
- `PaymentAttemptStatus`: `created` → `pending` (müşteri formda/3D'de) → `succeeded` | `failed` | `expired` | `superseded` (yeni deneme başladı) → (`succeeded` sonrası) `partially_refunded` | `refunded` | `voided`. Ayrıca `needs_review` (tutar uyuşmazlığı, geç ödeme vb.).
- `OrderPaymentStatus` (`orders.payment_status`): `unpaid`, `awaiting_transfer`, `cod_pending`, `paid`, `partially_refunded`, `refunded`, `failed`.

### 3.2 Ayarlar — `app/Settings/PaymentSettings.php` (grup `payment`)
| Alan | Not |
|---|---|
| `enabled_methods` | `['card','bank_transfer','cash_on_delivery']` alt kümesi |
| `card_gateway` | `iyzico` \| `paytr` (aynı anda bir kart sağlayıcısı aktif; ileride çoklu) |
| `iyzico_mode` | `test` \| `live` |
| `iyzico_test_api_key`, `iyzico_test_secret_key`, `iyzico_live_api_key`, `iyzico_live_secret_key` | **encrypted** |
| `iyzico_base_url_test`, `iyzico_base_url_live` | Varsayılanları resmi dokümandan **(doğrulanacak)**, `config/payments.php`'de |
| `paytr_mode` | `test` \| `live` |
| `paytr_merchant_id`, `paytr_merchant_key`, `paytr_merchant_salt` | key/salt **encrypted** (test/canlı ayrımı PayTR'de nasıl yapılıyor **doğrulanacak** — test bayrağı mı, ayrı anahtar mı) |
| `max_installments` | 1 = taksit kapalı |
| `installment_min_amount` | Taksit için alt sınır |
| `card_reservation_minutes` | Faz 6 `CheckoutSettings`'ten okunur |
| `bank_transfer_discount_percent` | Havale indirimi (Türkiye'de yaygın; Açık soru) |
| `bank_transfer_hold_hours` | 48 |
| `cod_fee` | kuruş, KDV dahil |
| `cod_fee_vat_rate` | 20 |
| `cod_max_order_amount` | Bu tutarın üstünde kapıda ödeme gizlenir |
| `cod_min_order_amount` | |
| `late_payment_policy` | `reinstate_or_review` \| `auto_refund` (§6.5) |

---

## 4. Dosya listesi — `app/Domain/Payment`

```
Contracts/PaymentGateway.php
Contracts/SupportsRefunds.php
Contracts/SupportsVoid.php
Contracts/SupportsStatusQuery.php
Contracts/SupportsInstallmentQuery.php      # isteğe bağlı: BIN'e göre taksit tablosu (hosted formda genelde gereksiz)
Data/PaymentRequest.php                     # order, payment, buyer, adresler, sepet satırları, callback URL'leri, maxInstallments
Data/BasketLine.php                         # ad, kategori, tutar (Money) — indirim dağıtılmış, kargo/ek ücret satırı dahil
Data/InitiationResult.php                   # sealed türler: RedirectToUrl | RenderIframe | RenderHostedForm | OfflineInstructions | Completed
Data/GatewayResult.php                      # status, providerPaymentId, paidAmount, installment, card info (maskeli), raw (maskeli)
Data/RefundRequest.php, Data/RefundResult.php
Data/GatewayCapabilities.php                # refunds, partialRefunds, void, installments, statusQuery, offline
Enums/PaymentMethod.php, PaymentAttemptStatus.php, OrderPaymentStatus.php, RefundStatus.php, RefundType.php, GatewayMode.php
Models/Payment.php, PaymentTransaction.php, PaymentCallback.php, Refund.php, BankAccount.php, BankTransferNotice.php
PaymentManager.php                          # Illuminate\Support\Manager; driver('iyzico'), extend() ile yeni sağlayıcı
PaymentMethodRegistry.php                   # checkout'ta hangi yöntemler hangi koşulda görünür
Drivers/Iyzico/IyzicoGateway.php
Drivers/Iyzico/IyzicoClient.php             # SDK sarmalayıcı veya Http istemcisi
Drivers/Iyzico/IyzicoSignature.php          # yanıt/webhook imza doğrulama (formül doğrulanacak)
Drivers/Iyzico/IyzicoPayloadMapper.php      # PaymentRequest → sağlayıcı alanları
Drivers/PayTR/PayTRGateway.php
Drivers/PayTR/PayTRClient.php
Drivers/PayTR/PayTRHash.php                 # token ve bildirim hash'i (formül doğrulanacak)
Drivers/PayTR/PayTRPayloadMapper.php
Drivers/BankTransfer/BankTransferGateway.php
Drivers/CashOnDelivery/CashOnDeliveryGateway.php
Drivers/Fake/FakePaymentGateway.php         # testler + yerel geliştirme (yalnızca local/testing ortamında kaydedilir)
Actions/InitiatePaymentAction.php
Actions/HandlePaymentCallbackAction.php
Actions/MarkPaymentSucceededAction.php      # tek "ödendi" yolu: tutar kontrolü, siparişi onayla, stok commit
Actions/MarkPaymentFailedAction.php
Actions/VerifyPendingPaymentAction.php      # sağlayıcıdan durum sorgu
Actions/RefundPaymentAction.php
Actions/ConfirmBankTransferAction.php
Actions/RejectBankTransferAction.php
Actions/SubmitBankTransferNoticeAction.php
Actions/CalculatePaymentFeeAction.php       # COD ücreti, havale indirimi → CartPricer'a CartAdjustment olarak
Events/PaymentInitiated.php, PaymentSucceeded.php, PaymentFailed.php, PaymentNeedsReview.php,
       RefundCompleted.php, BankTransferNoticeSubmitted.php
Jobs/ReconcilePendingPaymentsJob.php        # her 5 dk
Jobs/ReconcileUnknownRefundsJob.php
Support/PaymentPayloadRedactor.php          # kart, CVV, token, anahtar, TCKN, telefon maskeleme
Support/PaymentReferenceGenerator.php
Exceptions/PaymentAlreadyCompleted.php, AmountMismatch.php, InvalidSignature.php, GatewayUnavailable.php, RefundNotAllowed.php
Policies/PaymentPolicy.php, RefundPolicy.php, BankAccountPolicy.php
```

HTTP / Livewire / Filament:
```
app/Http/Controllers/Payment/PaymentReturnController.php        # tarayıcı dönüşü (iyzico callbackUrl, PayTR ok/fail URL)
app/Http/Controllers/Payment/PaymentNotificationController.php  # sunucu-sunucu bildirimi (PayTR bildirim URL, iyzico webhook)
app/Http/Controllers/Payment/PaymentPageController.php          # ödeme sayfası (iframe/form gömme)
app/Http/Requests/Payment/BankTransferNoticeRequest.php
app/Http/Requests/Payment/RefundRequest.php                     # admin (Filament action içinden de aynı kurallar)
app/Livewire/Checkout/PaymentStatusPoller.php                   # "ödemeniz doğrulanıyor" ekranı
app/Filament/Resources/BankAccountResource.php
app/Filament/Resources/PaymentResource.php                      # salt okunur liste + işlemler sekmesi
app/Filament/Pages/PaymentSettingsPage.php
config/payments.php                                             # sürücü sınıfları, varsayılan base URL'ler (doğrulanacak), timeout
routes/payments.php
```
`Support/Auth/Permissions` enum'una eklenecek: `ManagePayments` (iade, havale onayı) — `Admin` rolüne verilir, `Support` rolüne verilmez (Açık soru).

### 4.1 `PaymentGateway` arayüzü (taslak)
```php
interface PaymentGateway
{
    public function code(): string;
    public function capabilities(): GatewayCapabilities;
    public function isAvailableFor(Order $order): bool;          // tutar, para birimi, mod

    /** Sağlayıcıda ödeme oturumu açar. Transaction DIŞINDA çağrılır. */
    public function initiate(PaymentRequest $request): InitiationResult;

    /** Gelen isteği doğrular ve yorumlar; imza geçersizse InvalidSignature fırlatır. Durum DEĞİŞTİRMEZ. */
    public function parseCallback(Request $request, CallbackChannel $channel): GatewayResult;

    /** Callback için sağlayıcının beklediği HTTP yanıtı (PayTR düz metin onay vb. — doğrulanacak). */
    public function callbackResponse(GatewayResult $result): Response;
}
interface SupportsStatusQuery { public function query(Payment $payment): GatewayResult; }
interface SupportsRefunds    { public function refund(RefundRequest $request): RefundResult; }
interface SupportsVoid       { public function void(RefundRequest $request): RefundResult; }
```
Driver'lar **durum değiştirmez**; yalnızca sağlayıcı ile konuşur ve doğrulanmış `GatewayResult` döndürür. Durum değişikliği tek yerde: `MarkPaymentSucceededAction` / `MarkPaymentFailedAction`. Bu sayede tüm güvenlik kontrolleri (tutar, idempotency, kilit) sağlayıcıdan bağımsız ve tek kez yazılır.

---

## 5. Sağlayıcı akışları

### 5.1 iyzico (barındırılan ödeme formu)
1. `InitiatePaymentAction` → `IyzicoGateway::initiate`: ödeme formu başlatma isteği. Gönderilecekler: `reference` (sağlayıcıdaki karşılığı conversation/basket kimliği alanları — **doğrulanacak**), fiyat ve ödenecek fiyat, para birimi, izin verilen taksitler, `callbackUrl` = `route('payments.return', 'iyzico')`, alıcı bilgileri, teslimat/fatura adresi, sepet kalemleri.
   - **Sepet kalemleri toplamı ödeme tutarına eşit olmalı** (iyzico'nun bu kuralı **doğrulanacak**): `BasketLine` listesi indirim dağıtılmış satır tutarlarından + kargo + kapıda/hediye paketi ücretlerinden üretilir; toplamı `orders.grand_total` ile birebir eşitlenir (`Money::allocate`). Eşit değilse istek gönderilmez (exception + log).
   - Alıcı için kimlik numarası alanının zorunluluğu ve TCKN toplanmıyorsa ne gönderileceği **doğrulanacak** (Faz 6 Açık soru 3 ile bağlantılı).
   - Alıcı IP adresi gönderimi (gerçek istemci IP'si; proxy arkasında `TrustProxies` doğru ayarlanmalı).
2. Yanıttaki form içeriği/sayfa URL'si ve token `payments.provider_token`'a yazılır; müşteri ödeme sayfasına yönlendirilir (`RenderHostedForm` veya `RedirectToUrl` — hangisinin kullanılacağı, CSP etkisiyle birlikte **doğrulanacak**).
3. Müşteri kart + 3D Secure'u iyzico tarafında tamamlar; iyzico tarayıcıyı `callbackUrl`'e **POST** ile token göndererek döndürür.
4. `PaymentReturnController` → `HandlePaymentCallbackAction`: token ile **sunucudan iyzico'ya sonuç sorgusu** yapılır (`parseCallback` içinde). Gelen POST gövdesine tek başına güvenilmez.
5. Sorgu yanıtında doğrulananlar: ödeme durumu başarılı, `reference` eşleşmesi, fiyat = `payments.amount`, ödenen fiyat ≥ fiyat, para birimi, (varsa) yanıt imzası — imza alanı ve formülü **doğrulanacak**.
6. İade için gereken kalem bazlı işlem kimlikleri (iyzico'da iade kalem/işlem bazlı olabilir — **doğrulanacak**) `payments.meta.item_transactions` içinde saklanır.
7. iyzico webhook (bildirim) desteği ve imza başlığı **doğrulanacak**; destekleniyorsa `PaymentNotificationController` ikinci kanal olarak aynı `HandlePaymentCallbackAction`'ı kullanır (idempotent).
8. Aynı gün iptal (void) ile iade (refund) ayrımı ve kısmi iade kuralları **doğrulanacak**.

### 5.2 PayTR (iFrame API)
1. `PayTRGateway::initiate`: sunucudan PayTR'ye iframe token isteği. Gönderilecekler (alan adları **doğrulanacak**): mağaza no, kullanıcı IP'si, sipariş referansı (`merchant_oid` benzeri — **yalnızca harf/rakam olması gerekebilir, doğrulanacak**; bu yüzden `reference` alfanümerik üretilir), e-posta, tutar (biçim — kuruş mu ×100 mü **doğrulanacak**), sepet (kodlama biçimi **doğrulanacak**), taksit parametreleri, para birimi, test bayrağı, başarılı/başarısız dönüş URL'leri, imza (`PayTRHash` — HMAC tabanlı formül ve alan sırası **doğrulanacak**).
2. Dönen token ile `PaymentPageController` iFrame'i gösterir (CSP `frame-src` PayTR alanı — **doğrulanacak**).
3. Müşteri ödemeyi tamamlar; tarayıcı başarılı/başarısız URL'ye döner → **yalnızca "doğrulanıyor" ekranı** (`PaymentStatusPoller`); sipariş durumu değişmez.
4. PayTR sunucusu **bildirim URL'sine** (`route('payments.notify', 'paytr')`) POST eder: referans, durum, tutar(lar), imza. `PayTRHash::verify` ile `hash_equals` karşılaştırması; ardından `HandlePaymentCallbackAction`.
5. PayTR'nin beklediği yanıt (düz metin onay) ve onay alınmazsa tekrar deneme davranışı **doğrulanacak**; tekrar gelen bildirim idempotency ile `ignored_duplicate` olur ama yine de beklenen onay yanıtı döndürülür.
6. Bildirimdeki tutarın taksit vade farkını içerip içermediği ve hangi alanın sipariş tutarıyla karşılaştırılacağı **doğrulanacak**; kural: *sipariş tutarı alanı = `payments.amount`*, *tahsil edilen ≥ sipariş tutarı*.
7. PayTR bildirim kaynak IP listesi yayımlanıyorsa isteğe bağlı IP doğrulaması (**doğrulanacak**); imza doğrulaması her durumda zorunlu.
8. İade ve durum sorgulama API'leri ve imza biçimleri **doğrulanacak**.

### 5.3 Havale/EFT (`BankTransferGateway`, offline)
1. Sipariş `pending_payment`, `payment_status = awaiting_transfer`, rezervasyon süresi `bank_transfer_hold_hours`.
2. `initiate` → `OfflineInstructions`: aktif `bank_accounts`, tutar, **açıklamaya yazılacak sipariş no**, son ödeme zamanı. Aynı bilgiler e-postayla (Faz 12).
3. Müşteri isteğe bağlı `bank_transfer_notices` bildirimi gönderir (rate limit: 3/saat/sipariş).
4. Admin hesap hareketini kontrol eder → `ConfirmBankTransferAction` (yetki `ManagePayments`): gelen tutarı girer; tutar `grand_total` ile eşit değilse onaylamaz (eksik ödeme → `needs_review`, admin not düşer). Onayda `MarkPaymentSucceededAction` (tek yol).
5. Süre dolarsa Faz 6 `ReleaseExpiredReservationsJob` siparişi iptal eder; havale bildirimi bekleyen siparişler için süre bir kez otomatik uzatılabilir (ayar, Açık soru).
6. Havale indirimi varsa `CalculatePaymentFeeAction` negatif ayarlama olarak `CartPricer`'a girer ve satırlara dağıtılır (KDV matrahını düşürür).

### 5.4 Kapıda ödeme (`CashOnDeliveryGateway`, offline)
1. Uygunluk (`isAvailableFor`): ayarda açık, tutar min/max arasında, seçilen kargo yöntemi `supports_cod`, teslimat ili izinli.
2. Ek ücret `cod_fee` (KDV dahil, `cod_fee_vat_rate`) `orders.payment_fee_total`'a yazılır; checkout özetinde ayrı satır.
3. Sipariş oluşturulurken: `status = confirmed`, `payment_status = cod_pending`, stok rezervasyonu doğrudan `committed` (süre yok).
4. Tahsilat Faz 8'de: sipariş `delivered` olduğunda (veya kargo firması tahsilat bildirimiyle) admin/otomasyon `MarkPaymentSucceededAction` → `paid`.
5. Kötüye kullanım önlemi (isteğe bağlı): aynı telefon/e-postada teslim alınmamış COD siparişi varsa yeni COD gizlenir (Açık soru).

---

## 6. Eşzamanlılık, idempotency, çift ödeme

### 6.1 Referans üretimi
`PaymentReferenceGenerator`: `{PREFIX}{YYYY}{NNNNNN}P{attempt}` gibi **yalnızca harf/rakam** (ör. `TSB2026000123P1`); `payments.reference` unique. Sipariş no tire içerdiği için doğrudan gönderilmez. Sağlayıcıların uzunluk sınırları **doğrulanacak**.

### 6.2 Ödeme başlatma (`InitiatePaymentAction`)
```
1. Rate limit (payment-initiate: 10/dk/oturum, 20/saat/sipariş).
2. Transaction:
   a. orders lockForUpdate. payment_status paid/cod_pending ise → PaymentAlreadyCompleted.
      Sipariş cancelled ise → yeni checkout'a yönlendir.
   b. Aynı siparişin `pending` denemeleri → `superseded` (sağlayıcıda hâlâ tamamlanabilirler; §6.4).
   c. Yeni payments satırı (created), reference üret.
   d. Rezervasyonu uzat: reserved_until = max(mevcut, now + card_reservation_minutes)
      (müşteri ödeme sayfasındayken stok serbest kalmasın).
3. Transaction DIŞINDA: gateway->initiate() → payment_transactions(initiate) kaydı.
4. Transaction: payments.status = pending, provider_token, expires_at.
5. Sağlayıcı hata/timeout → payments.failed (failure_code) + müşteriye "tekrar dene".
```

### 6.3 Callback işleme (`HandlePaymentCallbackAction`) — tek giriş noktası
```
1. payment_callbacks satırı INSERT (idempotency_key unique). Unique ihlali → ignored_duplicate,
   sağlayıcının beklediği yanıtı dön, BİTİR.
2. gateway->parseCallback(): imza doğrula (hash_equals), gerekiyorsa sunucudan sorgula.
   Geçersiz → rejected, PaymentNeedsReview DEĞİL (gürültü) ama güvenlik log'u + metrik; 4xx/sağlayıcı yanıtı.
3. reference → payments bul. Bulunamazsa → rejected.
4. Transaction:
   a. payments lockForUpdate, ardından orders lockForUpdate (sabit kilit sırası: payment → order).
   b. payment zaten final (succeeded/failed/refunded) → processed (no-op), çık.
   c. Sonuç başarılı ise MarkPaymentSucceededAction:
      - Tutar: result.amount == payments.amount == orders.grand_total, para birimi eşit,
        paidAmount >= amount. Uyuşmazlık → payments.needs_review + PaymentNeedsReview, sipariş ödenmiş SAYILMAZ.
      - succeeded_order_id = order_id (unique) → ikinci başarılı ödeme burada DB hatasıyla yakalanır → §6.4.
      - orders.payment_status = paid, paid_at; TransitionOrderStatus(pending_payment → confirmed, actor gateway).
      - CommitStockReservationAction (active → committed; reserved_until = null).
   d. Başarısız ise MarkPaymentFailedAction: payments.failed; sipariş pending_payment kalır
      (müşteri rezervasyon süresi içinde yeniden deneyebilir).
5. afterCommit: PaymentSucceeded / PaymentFailed olayları (bildirimler kuyrukta).
6. Tarayıcı kanalı ise imzalı sipariş sonuç sayfasına yönlendir; sunucu kanalı ise sağlayıcı yanıtı.
```
- Callback rotaları **oturuma dayanmaz**: Sağlayıcıdan gelen çapraz site POST'unda `SameSite=Lax` çerezi gönderilmez; müşteri, `payments.uuid` + imzalı URL ile sonuç sayfasına yönlendirilir.
- Callback rotaları CSRF istisnası (`bootstrap/app.php` → `validateCsrfTokens(except: ['odeme/geri-donus/*', 'odeme/bildirim/*'])`), `throttle:payment-callback` (120/dk/IP).

### 6.4 Çift ödeme
| Senaryo | Önlem / sonuç |
|---|---|
| İki sekmede iki deneme başlatma | Sipariş kilidi; eski deneme `superseded`. |
| Eski (`superseded`) deneme de sağlayıcıda başarılı olur | `succeeded_order_id` unique ihlali → bu deneme `needs_review`, `late_payment_policy`'ye göre otomatik iade/void (`RefundPaymentAction`, sebep `duplicate_payment`) + admin bildirimi. |
| Aynı bildirimin tekrar gelmesi | `payment_callbacks` unique + payment final kontrolü. |
| Tarayıcı dönüşü ile sunucu bildiriminin aynı anda gelmesi | Aynı Action, aynı kilit; ikincisi no-op. |
| Ödendi, ama müşteri geri tuşuyla yeniden "öde"ye basar | `InitiatePaymentAction` adım 2a. |

### 6.5 Geç ödeme (rezervasyon süresi dolduktan sonra başarı)
`ReleaseExpiredReservationsJob` (Faz 6) siparişi iptal etmeden önce siparişin `pending` denemesi varsa `VerifyPendingPaymentAction` (durum sorgusu destekleyen sağlayıcıda) çağırır; ödeme sürüyorsa iptali erteler. Yine de iptalden sonra başarılı ödeme gelirse (kilit altında):
- `reinstate_or_review`: stok yeniden ayrılabiliyorsa (`ReserveStockAction` kilitli) sipariş `cancelled → confirmed` (özel geçiş, sebep `late_payment`) ve history; ayrılamıyorsa `needs_review` + admin bildirimi (admin iade eder veya tedarik eder).
- `auto_refund`: otomatik iade + müşteriye bilgilendirme.

### 6.6 Mutabakat
- `ReconcilePendingPaymentsJob` (5 dk): 15 dk'dan eski `pending` denemeler → `SupportsStatusQuery::query()` → aynı `MarkPayment*` Action'ları. Sorgu desteklemeyen sağlayıcıda `expires_at` sonrası `expired`.
- `ReconcileUnknownRefundsJob`: `unknown` iadeleri sorgular; 24 saat çözülemezse admin bildirimi.

---

## 7. İade (`RefundPaymentAction`)
```
Girdi: Payment, Money amount, ?items, reason, actor
1. Yetki: RefundPolicy (ManagePayments). Rate limit: 10/dk/kullanıcı.
2. Transaction: payments lockForUpdate;
   refundable = paid_amount_for_order(amount) − refunded_amount − pending refunds; amount <= refundable,
   sağlayıcı capabilities (kısmi iade/void) uygun mu; refunds satırı (pending) oluştur → tutarı "ayır".
3. Transaction DIŞINDA: aynı gün ve tam tutar ise ve destekleniyorsa void, değilse refund
   (gün sınırı ve kurallar sağlayıcıya göre — doğrulanacak). refunds.uuid idempotency/conversation kimliği.
4. Sonuç: succeeded → payments.refunded_amount += amount, status partially_refunded/refunded,
   orders.payment_status güncelle, RefundCompleted (Faz 8 sipariş durumunu ve stok iadesini yönetir).
   failed → refunds.failed, ayrılan tutar serbest. timeout → unknown (mutabakat işi).
```
- Vade farkı (`installment_fee`) iadesinin kim tarafından ve nasıl yapılacağı sağlayıcıya göre **doğrulanacak** (Açık soru).
- Kapıda ödeme ve havale iadeleri sağlayıcısızdır: `refunds.type = refund`, admin banka bilgisi girmez — iade dışarıda yapılır, kayıt "manuel iade" olarak tutulur (müşteri IBAN'ı sistemde saklanmaz; Açık soru).

---

## 8. Güvenlik

- **Kart verisi:** Sunucuya/loglara/DB'ye kart numarası, SKT, CVV gelmez. `PaymentPayloadRedactor`, anahtar listesine göre (`card*`, `cvc`, `cvv`, `pan`, `secret*`, `*key`, `token`, `identityNumber`, `gsmNumber`, `email`) değerleri maskeler; sağlayıcı yanıtında beklenmedik kart alanı görülürse de maskeler. Testle kanıtlanır.
- **İmza doğrulama:** Tüm karşılaştırmalar `hash_equals`; imzasız/eksik alanlı istek reddedilir. Gizli anahtarlar yalnızca `PaymentSettings`'ten (şifreli) okunur, loglanmaz, exception mesajına girmez.
- **Tutar doğrulama:** Sağlayıcının bildirdiği tutar ve para birimi her zaman `payments.amount` / `orders.grand_total` ile karşılaştırılır; istemciden gelen hiçbir tutar kullanılmaz.
- **Sipariş eşleşmesi:** Referans → payment → order zinciri; callback'teki sipariş kimliğine doğrudan güvenilmez.
- **Replay:** `payment_callbacks` idempotency + final durum kontrolü; ödeme `expires_at` sonrası başlatılan oturumlara ait "başarı" yine sorguyla doğrulanır.
- **Açık yönlendirme:** Dönüş URL'leri sunucuda `route()` ile üretilir; sorgu parametresinden yönlendirme hedefi alınmaz.
- **Rate limit:** `payment-initiate` 10/dk/oturum; `payment-callback` 120/dk/IP; `bank-transfer-notice` 3/saat/sipariş; `refund` 10/dk/admin.
- **CSP (Faz 14):** Sağlayıcı form/iFrame alanları `frame-src`/`script-src`/`form-action` listesine eklenir — alan adları **doğrulanacak**.
- **Mod güvenliği:** Canlı moda geçiş `ManageSettings` + şifre onayı (`password.confirm`) + aktivite kaydı. Test modunda mağaza önyüzünde ve panelde belirgin "TEST MODU" şeridi. `production` ortamında `fake` sürücüsü kaydedilmez; canlı ortamda test modu açıksa sağlık kontrolü uyarır.
- **Yetki:** İade ve havale onayı `ManagePayments`; tüm admin ödeme işlemleri `activity_log`'a (tutar, sebep, kullanıcı).
- **Loglama:** Ayrı `payments` log kanalı (günlük, saklama süresi Açık soru); kişisel veri yok, yalnızca referans/uuid.
- **Taksit kısıtları:** Mevzuat gereği bazı ürün gruplarında taksit sınırlı/yasak olabilir (ör. kuyum — gümüş/altın tesbih bu kapsama girer mi **doğrulanacak**); ürün/kategori bazlı `max_installments` alanı ile sepetteki en düşük sınır uygulanır.

---

## 9. Uygulama adımları

### 9.1 Doğrulama ve hazırlık
- [ ] iyzico resmi dokümanından doğrula: ödeme formu başlatma/sonuç sorgu akışı, alanlar, sepet toplamı kuralı, imza, webhook, iade/iptal kuralları, taksit parametreleri, test kartları, sandbox URL'leri
- [ ] PayTR resmi dokümanından doğrula: iFrame token isteği, hash formülü ve alan sırası, tutar biçimi, sepet kodlaması, `merchant_oid` kuralları, bildirim alanları ve beklenen yanıt, iade/durum sorgu API'leri, test modu
- [ ] Resmi SDK'ların bakım durumu ve PHP 8.6 uyumluluğu → SDK mı, `Http` istemcisi mi kararı (DECISIONS.md)
- [ ] Doğrulanan bilgileri driver içi sabitler + `config/payments.php` + bu belgede "(doğrulandı: tarih, kaynak)" notu
- [ ] Sandbox hesaplarını **kullanıcı** açar ve test anahtarlarını panelden girer (anahtarlar depoya girmez)

### 9.2 Çekirdek
- [ ] Migration'lar: `payments`, `payment_transactions`, `payment_callbacks`, `refunds`, `bank_accounts`, `bank_transfer_notices`
- [ ] Enum'lar, modeller, `Payment` üzerinde `succeeded_order_id` mantığı
- [ ] `PaymentSettings` (encrypted alanlar) + settings migration + `PaymentSettingsPage` (mod değişiminde şifre onayı)
- [ ] `PaymentGateway` ve yetenek arayüzleri, DTO'lar, `InitiationResult` türleri
- [ ] `PaymentManager` + `PaymentMethodRegistry` + `config/payments.php`
- [ ] `PaymentPayloadRedactor` + `payments` log kanalı
- [ ] `PaymentReferenceGenerator`
- [ ] `FakePaymentGateway` (senaryolar: success, fail, amount_mismatch, invalid_signature, timeout, late_success)

### 9.3 Akış Action'ları
- [ ] `InitiatePaymentAction` (§6.2) ve Faz 6 `PlaceOrderAction` sonrası bağlantı
- [ ] `HandlePaymentCallbackAction` (§6.3), `MarkPaymentSucceededAction`, `MarkPaymentFailedAction`
- [ ] `PaymentReturnController`, `PaymentNotificationController`, `PaymentPageController`, `routes/payments.php`, CSRF istisnaları, rate limiter'lar
- [ ] `PaymentStatusPoller` Livewire ("ödemeniz doğrulanıyor", imzalı URL, 2 sn aralık, 60 sn sonra "e-postanızı kontrol edin")
- [ ] Geç ödeme politikası (§6.5) ve `ReleaseExpiredReservationsJob` entegrasyonu
- [ ] `VerifyPendingPaymentAction`, `ReconcilePendingPaymentsJob`

### 9.4 Sürücüler
- [ ] `IyzicoGateway` (+ Client, Signature, PayloadMapper), sandbox ile uçtan uca deneme
- [ ] `PayTRGateway` (+ Client, Hash, PayloadMapper), test modu ile uçtan uca deneme
- [ ] `BankTransferGateway` + `BankAccountResource` + müşteri bildirim formu + `ConfirmBankTransferAction` / `RejectBankTransferAction`
- [ ] `CashOnDeliveryGateway` + `CalculatePaymentFeeAction` (CartAdjustment) + uygunluk kuralları
- [ ] Taksit: ürün/kategori `max_installments` (Faz 4 şemasına ek kolon), sepet bazlı en düşük sınır, sağlayıcıya iletim

### 9.5 İade
- [ ] `RefundPaymentAction` (void/refund seçimi, kısmi iade), `ReconcileUnknownRefundsJob`
- [ ] Filament `PaymentResource` (salt okunur; işlemler ve callback'ler sekmesi, maskeli payload görünümü)
- [ ] `Permissions::ManagePayments` ekle, rollere dağıt, `RefundPolicy`

### 9.6 Kapanış
- [ ] Pest testleri (§10) yeşil; `composer check` temiz
- [ ] Güvenlik incelemesi: imza, tutar, idempotency, redaction, CSRF istisnaları, yetki
- [ ] SECURITY.md (callback, rate limit, CSP alanları), ARCHITECTURE.md, DECISIONS.md, CHANGELOG.md, PLAN.md güncelle

---

## 10. Pest test planı

Testlerde ağ çağrısı yapılmaz: `FakePaymentGateway` akış testleri için; iyzico/PayTR sürücüleri için `Http::fake()` + sandbox'tan alınıp **anonimleştirilmiş** yanıt fixture'ları (`tests/Fixtures/Payments/{iyzico,paytr}/*.json`).

**Birim**
- `PayTRHash` / `IyzicoSignature`: resmi dokümandaki örnek vektörlerle (doğrulandıktan sonra) doğru imza; tek karakter değişince geçersiz.
- `PayloadMapper`: sepet kalemleri toplamı = `grand_total` (indirim, kargo, COD ücreti, kuruş artığı dahil); tutar biçim dönüşümü; referans alfanümerik.
- `PaymentPayloadRedactor`: kart/CVV/anahtar/TCKN/telefon alanları maskeli, iç içe dizilerde de.
- `PaymentReferenceGenerator`: biçim ve benzersizlik.
- `CalculatePaymentFeeAction`: COD ücreti KDV'si; havale indiriminin satırlara dağıtımı.

**Feature (sahte gateway)**
- Başarılı kart ödemesi: sipariş `confirmed`, `payment_status=paid`, rezervasyon `committed`, `PaymentSucceeded` bir kez.
- **Aynı callback iki kez** → tek durum değişikliği, ikinci `ignored_duplicate`, olay tek.
- Tarayıcı dönüşü + sunucu bildirimi aynı anda → tek değişiklik.
- **Geçersiz imza** → `rejected`, sipariş değişmez.
- **Tutar uyuşmazlığı** (eksik veya farklı para birimi) → `needs_review`, sipariş ödenmemiş.
- Başarısız ödeme → sipariş `pending_payment`, yeniden deneme mümkün; yeni deneme eskisini `superseded` yapar.
- **Çift ödeme:** superseded deneme de başarılı → `succeeded_order_id` çakışması, `needs_review` + otomatik iade çağrısı (politikaya göre).
- **Ödenmiş siparişte yeniden ödeme başlatma** → `PaymentAlreadyCompleted`.
- **Geç ödeme:** rezervasyon süresi doldu, sipariş iptal; sonra başarı → stok varsa yeniden onay, yoksa `needs_review`.
- Tarayıcı başarılı sayfasına doğrudan gitmek (callback olmadan) siparişi ödenmiş yapmaz.
- Callback rotası CSRF token'sız kabul edilir; oturum çerezi olmadan çalışır.
- Rate limit: 11. ödeme başlatma 429.
- Havale: bildirim gönderimi; admin onayı `paid`; tutar eksikse onaylanmaz; `Support` rolü onaylayamaz (403).
- Kapıda ödeme: limit üstü tutarda yöntem görünmez; `supports_cod=false` kargo ile görünmez; sipariş `confirmed` + `cod_pending`, ücret toplamda.
- İade: kısmi iade iki kez → toplam `refunded_amount`; iade edilebilirden fazlası reddedilir; timeout → `unknown` → mutabakat ile `succeeded`.
- Test modu: `production` ortamında fake sürücüsü çözümlenemez.
- Mutabakat işi: 15 dk'lık `pending` deneme sorgulanır ve sonuca bağlanır.

**Sürücü entegrasyon (Http::fake)**
- iyzico: başlatma isteği gövdesi beklenen alanları içerir (anahtar maskeli loglanır); sonuç sorgusu başarılı/başarısız fixture'ları doğru `GatewayResult`'a dönüşür.
- PayTR: token isteği hash'i doğru; bildirim fixture'ı doğru yanıtı (sağlayıcının beklediği onay) döndürür.
- **Manuel sandbox testi (CI dışı, kontrol listesi):** başarılı 3D, 3D başarısız, taksitli ödeme, iade, aynı gün iptal — her iki sağlayıcıda.

---

## 11. Kabul kriterleri

- [ ] Kartla ödeme iyzico ve PayTR test ortamlarında 3D Secure ile uçtan uca çalışıyor; taksit seçenekleri ayar ve ürün kısıtlarına uyuyor.
- [ ] Sipariş yalnızca sunucu tarafında doğrulanmış (imza + tutar + referans) sonuçla "ödendi" oluyor.
- [ ] Aynı callback'in tekrarlanması veya eşzamanlı gelmesi tek durum değişikliği üretiyor; bir siparişte iki başarılı ödeme kalıcı olarak kaydedilemiyor.
- [ ] Havale/EFT banka hesapları panelden yönetiliyor, admin onayıyla sipariş ödeniyor.
- [ ] Kapıda ödeme ek ücret ve kısıtlarıyla çalışıyor.
- [ ] Tam ve kısmi iade (ve destekleniyorsa aynı gün iptal) panelden yapılabiliyor, durumları mutabakatla netleşiyor.
- [ ] Hiçbir log/DB kaydında kart numarası, CVV, gizli anahtar bulunmuyor (redaction testi + manuel log incelemesi).
- [ ] Test/canlı mod ayrı anahtarlarla, şifre onayıyla değiştirilebiliyor; test modu görünür şekilde işaretli.
- [ ] Tüm sağlayıcıya özgü ayrıntılar resmi dokümandan doğrulanmış ve kaynak/tarih notu eklenmiş.
- [ ] `composer check` temiz; güvenlik incelemesi kapatılmış.

---

## 12. Açık sorular

1. **SDK mı, kendi istemcimiz mi?** Resmi SDK'ların güncelliği ve PHP 8.6 uyumu kontrol edilecek.
2. **Aynı anda iki kart sağlayıcısı** (ör. müşteri seçsin veya biri düşerse diğeri) gerekli mi? Plan tek aktif kart sağlayıcısı varsayıyor.
3. **Taksit vade farkı:** Müşteriye mi yansıtılacak, mağaza mı üstlenecek? Faturada ayrı satır olacak mı (muhasebe ile **doğrulanacak**)? İadesi nasıl?
4. **Taksit mevzuatı:** Gümüş/altın içeren tesbihler kuyum kapsamında taksit kısıtına girer mi? Güncel BDDK düzenlemesinden **doğrulanacak**.
5. **iyzico alıcı kimlik numarası** zorunluysa TCKN toplamadığımız durumda ne gönderilecek? (Faz 6 Açık soru 3.)
6. **Havale indirimi** olacak mı, oranı? Havale süresi dolunca otomatik uzatma?
7. **Kapıda ödeme** nakit/kartla tahsilat ayrımı ve kargo firmasının tahsilat bildirimi (Faz 8 kargo entegrasyonu) — ilk sürümde manuel mi?
8. **Geç ödeme politikası** varsayılanı: `reinstate_or_review` mı `auto_refund` mı?
9. **Havale/COD iadesinde müşteri IBAN'ı** sistemde toplanacak mı (KVKK)? Öneri: toplanmasın, dışarıda yapılsın.
10. **`ManagePayments` yetkisi** `Support` rolüne verilecek mi? Öneri: hayır, yalnızca `Admin`.
11. **Ödeme logları saklama süresi** (yasal yükümlülükler ve KVKK dengesi) — Faz 13 ile birlikte belirlenecek.
12. **PCI DSS uyum belgesi** (SAQ A) sağlayıcı tarafından talep edilecek mi? Sağlayıcı sözleşmesinden **doğrulanacak**.
