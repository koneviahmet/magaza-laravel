# Faz 10 — Kampanya, Kupon ve Fiyatlandırma Kuralları: Uygulama Planı

> **Durum:** Taslak plan · **Bağımlılıklar:** Faz 2 (`Money`, `VatCalculator`, ayarlar), Faz 4 (ürün/varyant/kategori/marka, fiyat ve indirimli fiyat), Faz 6 (sepet servisi, kargo hesaplayıcı, checkout), Faz 8 (sipariş satırları, iade), Faz 9 (müşteri, müşteri grubu alanı), Faz 13 (fiyat geçmişi ve "son 30 günün en düşük fiyatı").
> **Bağlantılı belgeler:** [PLAN.md](../PLAN.md) · [ARCHITECTURE.md](../ARCHITECTURE.md) · [SECURITY.md](../SECURITY.md)
>
> ⚠️ **Hukuki not:** Bu plan hukuki tavsiye değildir. İndirim duyurusu, kampanya koşulları ve fiyat gösterimi ile ilgili "🔎 Doğrulanacak" maddeler hukukçu veya resmi kaynakla teyit edilmelidir (6502 sayılı TKHK, Ticari Reklam ve Haksız Ticari Uygulamalar Yönetmeliği, Fiyat Etiketi Yönetmeliği).

---

## 1. Amaç ve kapsam

Sepet ve siparişe uygulanan tüm indirimleri **tek, deterministik, test edilebilir bir kural motorunda** toplamak. Motor saf (yan etkisiz) hesap yapar; kupon kullanım sayacı gibi yan etkiler yalnızca sipariş oluşturma anında, kilitli transaction içinde gerçekleşir.

**Kapsamda:**
- **Kuponlar:** yüzde, sabit tutar, ücretsiz kargo; min. sepet tutarı/adedi, toplam ve müşteri başı kullanım limiti, tarih aralığı, ürün/kategori/marka kapsamı ve hariç tutma, ilk siparişe özel, müşteri grubuna özel, tek kullanımlık toplu kod üretimi.
- **Otomatik kampanyalar:** kategori/marka/ürün indirimi, X al Y öde, N. ürüne %Z, sepet tutarına göre kademeli indirim, X TL üzeri ücretsiz kargo (Faz 6'daki kargo kuralından ayrı, kampanya olarak), hediye ürün (ileride).
- **Müşteri grubu bazlı fiyat** (bayi/toptan) — isteğe bağlı modül, kampanyalardan *önce* temel fiyatı belirler.
- **Öncelik ve birleşebilirlik kuralları.**
- **Hediye çeki** — yalnızca veri modeli ve arayüz hazırlığı; uygulama ileride (§4.6).

**Kapsam dışı:** Sadakat puanı, referans/arkadaşını getir, çekiliş (çekilişler Milli Piyango İdaresi iznine tabidir 🔎 — yapılmayacak), dinamik fiyatlama.

---

## 2. Paketler

| Paket | Karar | Gerekçe |
|---|---|---|
| Hazır kupon/kampanya paketi (ör. `laravel-promocodes`, sepet paketlerinin kampanya modülleri) | **Kullanılmaz** | Para hesabı float veya kendi para tipiyle; `Money` + KDV satır dağıtımı + birleşebilirlik kuralları ihtiyacımızı karşılamıyor; iş mantığının çekirdeği olduğu için kontrol bizde olmalı |
| (mevcut) `spatie/laravel-activitylog` | Kullanılır | Kampanya/kupon oluşturma-değiştirme denetim izi |
| (Faz 14) Turnstile | Kullanılır | Kupon denemesi eşiği aşılınca CAPTCHA yerine görünmez doğrulama |

Yeni bir Composer paketi **gerekmez**.

---

## 3. Veri modeli

```
customer_groups
  id, name, code (unique: retail, wholesale, dealer), is_default, 
  prices_include_vat (bool — bayi için KDV hariç gösterim), min_order_amount (int kuruş, nullable),
  timestamps

customer_group_prices
  id, customer_group_id FK, variant_id FK, price (int kuruş), min_quantity (default 1),
  starts_at, ends_at (nullable), timestamps
  unique(customer_group_id, variant_id, min_quantity)

promotions                       -- otomatik kampanyalar VE kuponların ortak kural tanımı
  id, name (translatable), public_label (translatable — sepette görünen ad),
  description (translatable — kampanya koşulları metni, kampanya sayfasında gösterilir),
  type (enum: automatic, coupon),
  action_type (enum: percentage_off, fixed_amount_off, fixed_price, buy_x_get_y,
               nth_item_discount, tiered_discount, free_shipping),
  action_config (json — tipe göre şema, bkz. §5.3),
  target (enum: line, cart, shipping),
  priority (int, küçük önce), 
  stacking (enum: stackable, exclusive, exclusive_in_group),
  stack_group (string nullable — aynı gruptaki "exclusive_in_group" kampanyalar birbirini dışlar),
  stop_further (bool — uygulanınca daha düşük öncelikliler değerlendirilmez),
  applies_to_sale_items (bool — zaten indirimli ürünlere uygulanır mı),
  max_discount_amount (int kuruş nullable — "en fazla 200 TL"),
  usage_limit (int nullable), usage_count (int, default 0),
  usage_limit_per_customer (int nullable),
  starts_at, ends_at (nullable), is_active,
  customer_group_ids (json nullable) | first_order_only (bool),
  created_by, timestamps, soft deletes
  index: (is_active, type, starts_at, ends_at), priority

promotion_conditions
  id, promotion_id FK, type (enum: min_subtotal, min_quantity, product_in, product_not_in,
       category_in, category_not_in, brand_in, attribute_value_in, customer_group_in,
       first_order, shipping_method_in, payment_method_in, province_in),
  operator (enum: in, not_in, gte, lte, eq), value (json),
  timestamps
  -- tüm koşullar AND; OR gerekirse ileride condition_groups

coupons
  id, promotion_id FK (type=coupon), code (unique, büyük harf normalize, A-Z 2-9),
  batch_id (nullable — toplu üretim), usage_limit (nullable — promosyon limitini ezer, tek kullanımlık için 1),
  usage_count, customer_id (nullable — kişiye özel kupon), expires_at (nullable — promosyondan erken),
  is_active, timestamps
  index: code unique, batch_id

coupon_batches
  id, promotion_id, prefix, quantity, code_length, created_by, created_at

promotion_redemptions            -- kullanım kaydı; sayaçların doğruluk kaynağı
  id, promotion_id, coupon_id (nullable), order_id, customer_id (nullable),
  customer_email_hash (misafir başına limit için, sha256(lower(email)+pepper)),
  discount_amount (int kuruş), currency, status (enum: reserved, confirmed, released),
  created_at, updated_at
  unique(order_id, promotion_id)

order_adjustments                -- Faz 8 sipariş tablosuna eklenir; sipariş anındaki kopya
  id, order_id, order_item_id (nullable — satır indirimi ise), promotion_id (nullable),
  coupon_code (string snapshot), label (snapshot), target (line|cart|shipping),
  amount (int kuruş, negatif değil, "indirim" olarak), vat_rate (satır payı için),
  created_at

coupon_attempts                  -- brute-force izleme (veya yalnızca Redis sayaçları + log)
  id, session_hash, ip_hash, customer_id (nullable), code_hash, success (bool), created_at
  -- 30 gün sonra temizlenir

gift_cards (ileride — yalnızca şema taslağı)
  id, code_hash (kod düz saklanmaz), last4, initial_balance, balance, currency,
  expires_at, issued_order_id, status, timestamps
gift_card_transactions
  id, gift_card_id, order_id, amount, type (issue|redeem|refund), created_at
```

> **Sipariş anı kopyası:** Uygulanan her indirim `order_adjustments`'a etiket, kod ve tutarıyla kopyalanır. Kampanya sonradan değişse/silinse de sipariş, fatura ve iade hesapları değişmez.

---

## 4. Kural motoru tasarımı

### 4.1 Genel akış (boru hattı)

```
CartContext (DTO, salt okunur)
   │
   ├─ 1. PriceResolver (Faz 4)   → satır temel birim fiyatı; bu fazda müşteri grubu katmanıyla
   │      dekore edilir: customer_group_price > ürün indirimli fiyatı (tarih içindeyse) > liste fiyatı
   │
   ├─ 2. Aday kampanyaları topla  → aktif, tarih içinde, müşteri grubuna uygun otomatik kampanyalar
   │                                + sepete girilmiş kupon(lar)ın promosyonları
   │
   ├─ 3. Uygunluk (eligibility)    → her promosyonun koşulları CartContext'e karşı (saf fonksiyon)
   │                                + kullanım limiti ön kontrolü (salt okuma)
   │
   ├─ 4. Kombinasyon seçimi        → öncelik + birleşebilirlik kuralları (§4.3)
   │
   ├─ 5. Uygulama sırası           → target=line → target=cart → target=shipping
   │                                her adım bir önceki adımın KALAN tutarı üzerinden hesaplar
   │
   ├─ 6. Satıra dağıtım            → cart/shipping indirimleri Money::allocate ile satırlara (§4.4)
   │
   └─ 7. PromotionResult (DTO)     → satır ayarlamaları, sepet ayarlamaları, kargo ayarlaması,
                                     uygulanan/reddedilen promosyonlar + sebep kodları,
                                     "yönlendirme" mesajları ("150 ₺ daha ekleyin, kargo bedava")
```

- **Saf ve deterministik:** `CalculatePromotionsAction::execute(CartContext): PromotionResult` DB'ye yazmaz; aynı girdi → aynı çıktı. Zaman `CartContext::$now` ile verilir (testte `travelTo` gerekmez).
- **Faz 6 ile bağlantı:** Faz 6 `CartPricer` bir `CartAdjustment` sözleşmesi (genişletme noktası) ve satırda `discount_amount` / sepette `discount_total` alanları tanımlar. Bu faz `PromotionCartAdjustment implements CartAdjustment` ile motoru oraya takar; `CartPricer`'ın satır KDV ve `allocate` mantığı **tekrar yazılmaz**, motorun `AdjustmentSet` çıktısı `CartPricer`'a verilir. `order_items.discount_amount` (Faz 6/8) satır toplamını, `order_adjustments` ise hangi kampanyadan geldiğinin kırılımını tutar.
- **Her yerde aynı motor:** Sepet çekmecesi, checkout özeti ve `PlaceOrderAction` aynı Action'ı çağırır. İstemciden gelen indirim/fiyat **hiç kullanılmaz** (SECURITY.md fiyat bütünlüğü).
- **Önbellek:** Aktif otomatik kampanya listesi etiketli cache (`promotions`), kampanya kaydedilince temizlenir. Uygunluk hesabı cache'lenmez.

### 4.2 Arayüzler

```php
namespace App\Domain\Promotion\Contracts;

interface Condition                     // her koşul tipi bir sınıf
{
    public function passes(CartContext $cart, PromotionDefinition $promotion): bool;
    public function failureReason(): RejectionReason;   // enum: MinSubtotalNotMet, NotEligibleGroup, ...
}

interface PromotionAction                // her action_type bir sınıf
{
    /** Uygulanabilir satırlara indirim tutarlarını hesaplar; Money dışında tip kullanmaz. */
    public function apply(WorkingCart $cart, PromotionDefinition $promotion): AdjustmentSet;
}
```

`ConditionRegistry` ve `PromotionActionRegistry` — `action_type`/`condition.type` → sınıf eşlemesi; siteler `sites/{code}/bootstrap.php` üzerinden yeni tip kaydedebilir (ARCHITECTURE genişletme noktası).

### 4.3 Öncelik ve birleşebilirlik

**Alanlar:** `priority` (int, küçük önce), `stacking` (`stackable` | `exclusive` | `exclusive_in_group` + `stack_group`), `stop_further` (bool).

**Algoritma (deterministik, sınırlı kombinasyon):**
1. Uygun adayları `(target sırası, priority, id)` ile sırala.
2. `stackable` olanlar sırayla uygulanır (bir "yığın").
3. `exclusive_in_group`: aynı `stack_group` içinde yalnızca **en yüksek indirimi veren** bir tanesi yığına girer (eşitlikte düşük `priority`, sonra düşük `id`).
4. `exclusive`: tek başına uygulanır. Motor, **(a) stackable yığının toplam indirimi** ile **(b) her exclusive adayın tek başına indirimi**ni karşılaştırır ve müşteri lehine olan seçeneği seçer (en iyi seçim — "best for customer"). Eşitlikte priority. Aday sayısı küçük olduğundan (O(n)) performans sorunu yok.
5. `stop_further = true` olan bir promosyon uygulandıysa aynı `target` içinde ondan daha düşük öncelikliler atlanır.
6. **Kupon sınırı:** Sepette varsayılan en fazla **1 kupon** (`PromotionSettings::max_coupons_per_order`). Kupon, otomatik kampanyalarla birleşebilir mi → kuponun kendi `stacking` alanı belirler.
7. `applies_to_sale_items = false` ise zaten indirimli fiyatla satılan satırlar o promosyonun kapsamından çıkar.
8. Reddedilen kupon için `PromotionResult::rejected[]` sebep kodu döner (ör. `not_combinable_with_active_campaign`).

> Alternatif (yalnızca öncelik sırası, "en iyi seçim" yok) daha basit ama yöneticinin yanlış öncelik vermesiyle müşteri aleyhine sonuç doğurabilir. Öneri: en iyi seçim; **açık soru §11**.

### 4.4 Money ile hesap kuralları

- Tüm tutarlar `Money` (integer kuruş); float yok. Oran `Money::percentage(int|string)` (yarım yukarı), kesir `multiplyRatio`.
- **Yüzde indirim satır toplamına uygulanır**, birim fiyata değil: `lineTotal = unitPrice->multiply(qty)`, `discount = lineTotal->percentage(15)`. (Birim başına yuvarlayıp çarpmak kuruş kaymasına yol açar.)
- **Sabit tutar / sepet indirimi satırlara dağıtılır:** `Money::allocate(...$eligibleLineTotalsInKurus)` → kuruş kaybı olmadan oransal dağıtım. Gerekçe: (1) farklı KDV oranlı satırlar (%1/%10/%20) için KDV'nin doğru hesaplanması, (2) kısmi iadede iade tutarının doğru bulunması, (3) e-Arşiv faturada satır bazlı iskonto.
- **KDV:** `CommerceSettings::prices_include_vat = true` iken indirim **brüt** (KDV dahil) tutardan düşülür; ardından satır KDV'si `VatCalculator::vatFromGross(netLineGross, rate)` ile yeniden hesaplanır. KDV hariç modda (bayi grubu) indirim net tutardan düşülür, KDV sonra eklenir. Faturada iskonto gösterimi muhasebe/e-Arşiv entegratörüyle 🔎 doğrulanacak.
- **Sınırlar (clamp):** Satır indirimi satır kalan tutarını aşamaz; sepet toplamı negatif olamaz; kargo indirimi kargo ücretini aşamaz; `max_discount_amount` uygulanır. Clamp sonrası fark tekrar dağıtılmaz (açıkça `capped=true` işaretlenir).
- **Para birimi:** `CartContext` tek para birimindedir; promosyon `fixed_amount` değerleri mağaza para biriminde saklanır; uyuşmazlıkta `CurrencyMismatchException` (Faz 2'de var) — çoklu para birimi geldiğinde promosyona `currency` alanı eklenir.
- **Kademeli indirim:** `tiers: [{min_subtotal: 50000, percent: 5}, {min_subtotal: 100000, percent: 10}]` — en yüksek karşılanan kademe; eşikler indirim öncesi uygun satır toplamıyla karşılaştırılır (belgelenmiş kural; açık soru: otomatik kampanyalar düştükten sonraki tutar mı?).

### 4.5 Action tipleri ve `action_config` şemaları

| action_type | target | action_config örneği | Hesap |
|---|---|---|---|
| `percentage_off` | line/cart | `{"percent": "15"}` | Uygun satır toplamları × %; cart ise toplam × % sonra dağıtım |
| `fixed_amount_off` | line/cart | `{"amount": 10000}` (100,00 ₺) | line: satır başına (adet bazlı ise `per_unit: true`); cart: dağıtım |
| `fixed_price` | line | `{"amount": 49900}` | Birim fiyat = sabit; indirim = fark (negatifse uygulanmaz) |
| `buy_x_get_y` | line | `{"buy": 3, "pay": 2, "cheapest_free": true}` | Uygun birimler fiyata göre artan sıralanır; her `buy` grubunda en ucuz `buy-pay` birim bedava (veya `percent`) |
| `nth_item_discount` | line | `{"nth": 2, "percent": "50", "repeat": true}` | Birimler pahalıdan ucuza; her n. birime % (müşteri lehine tercih açık soru) |
| `tiered_discount` | cart | `{"tiers": [...]}` | §4.4 |
| `free_shipping` | shipping | `{"methods": ["standard"]}` | Seçili kargo yönteminin ücreti kadar indirim |

Birim bazlı tiplerde (X al Y öde, N. ürün) satırlar **birimlere açılır** (qty=3 → 3 birim), hesaplanan indirim tekrar satıra toplanır — böylece farklı fiyatlı varyantlar doğru eşleşir.

### 4.6 Hediye çeki (ileride)
- Hediye çeki **indirim değil, ödeme aracıdır**: promosyon motoruna girmez, KDV matrahını düşürmez; checkout'ta ödeme adımında bakiye olarak kullanılır (Faz 7 `PaymentGateway` driver'ı `GiftCardGateway`). Muhasebe/KDV ve satış anında faturalandırma 🔎 mali müşavirle doğrulanacak.

### 4.7 Kupon kullanım akışı (yan etkili kısım)

```
ApplyCouponAction (sepet)      → normalize → rate limit → kod var mı/aktif mi/tarih → motoru çalıştır
                                 → uygunsa sepette coupon_code saklanır (sepet tablosu, Faz 6)
PlaceOrderAction (Faz 6/8)     → DB::transaction:
                                   1. motoru tekrar çalıştır (fiyat/stok gibi indirim de yeniden doğrulanır)
                                   2. ReservePromotionUsageAction: promotions + coupons satırlarını
                                      lockForUpdate; limitleri promotion_redemptions sayımıyla kontrol;
                                      usage_count artır; redemption status=reserved
                                   3. order_adjustments yaz
ConfirmPromotionUsageAction    → PaymentReceived event'i → status=confirmed
ReleasePromotionUsageAction    → ödeme başarısız / sipariş iptal (ödeme öncesi) → status=released,
                                 usage_count azalt (tek kullanımlık kupon tekrar kullanılabilir olur)
```
- İadede (RMA) kupon iadesi **yapılmaz** (varsayılan; ayarlanabilir — açık soru).
- Ödeme tamamlanmamış "reserved" kayıtlar için zaman aşımı job'ı (ör. 60 dk) → release.

---

## 5. Dosya listesi

### Domain — `app/Domain/Promotion/`
```
Models/Promotion.php, PromotionCondition.php, Coupon.php, CouponBatch.php,
       PromotionRedemption.php, CustomerGroup.php, CustomerGroupPrice.php, CouponAttempt.php
Enums/PromotionType.php, ActionType.php, PromotionTarget.php, StackingMode.php,
      ConditionType.php, RedemptionStatus.php, RejectionReason.php
Contracts/Condition.php, PromotionAction.php
Data/CartContext.php, CartLineContext.php, PromotionDefinition.php, WorkingCart.php,
     Adjustment.php, AdjustmentSet.php, PromotionResult.php, AppliedPromotion.php, RejectedPromotion.php
Engine/PromotionEngine.php              (boru hattı)
Engine/CombinationResolver.php          (§4.3)
Engine/DiscountAllocator.php            (Money::allocate sarmalayıcı, KDV oranı bazlı gruplama)
Engine/ConditionRegistry.php, PromotionActionRegistry.php
Engine/Conditions/{MinSubtotal,MinQuantity,ProductIn,CategoryIn,BrandIn,AttributeValueIn,
                   CustomerGroupIn,FirstOrder,ShippingMethodIn,PaymentMethodIn,ProvinceIn}Condition.php
Engine/Actions/{PercentageOff,FixedAmountOff,FixedPrice,BuyXGetY,NthItemDiscount,
                TieredDiscount,FreeShipping}Action.php
Pricing/CustomerGroupPriceResolver.php  (Faz 4 PriceResolver'ını dekore eder; container'da bağlanır)
Integration/PromotionCartAdjustment.php (Faz 6 CartAdjustment sözleşmesi → PromotionEngine)
Actions/CalculatePromotionsAction.php
Actions/ApplyCouponAction.php
Actions/RemoveCouponAction.php
Actions/ReservePromotionUsageAction.php
Actions/ConfirmPromotionUsageAction.php
Actions/ReleasePromotionUsageAction.php
Actions/GenerateCouponBatchAction.php   (kriptografik rastgele, çakışma kontrolü, chunk insert)
Actions/CreatePromotionAction.php / UpdatePromotionAction.php (action_config şema doğrulaması)
Actions/DuplicatePromotionAction.php
Actions/BuildCartContextAction.php      (Faz 6 Cart → CartContext)
Events/CouponApplied.php, CouponRejected.php, PromotionRedeemed.php, PromotionUsageReleased.php,
       PromotionActivated.php, PromotionExpired.php
Listeners/ConfirmUsageOnPaymentReceived.php, ReleaseUsageOnOrderCancelled.php
Jobs/ReleaseStaleReservationsJob.php, PurgeCouponAttemptsJob.php, ExportCouponBatchJob.php (CSV)
Support/CouponCodeNormalizer.php        (trim, büyük harf, Türkçe İ/ı → I güvenli dönüşüm)
Support/CouponRateLimiter.php
Rules/ValidActionConfig.php             (FormRequest/Filament doğrulaması)
```

### Policies
```
PromotionPolicy.php     (Permissions::ManagePromotions)
CouponPolicy.php
CustomerGroupPolicy.php (Permissions::ManageCustomers + ManagePromotions)
```

### Notifications (Faz 12 ile birlikte)
```
PersonalCouponIssued.php         (kişiye özel kupon — pazarlama iletisi → İYS izni gerekir 🔎)
PromotionEndingSoonAdminNotice.php (opsiyonel)
CouponAbuseDetectedAdminNotice.php (eşik aşımı)
```

### Livewire — `app/Livewire/Cart/`
```
CouponForm.php           (sepet/checkout; uygula/kaldır; hata mesajları genel)
PromotionSummary.php     (uygulanan indirimler listesi, "X TL daha ekle" ipuçları)
ProductPromotionBadge.php (ürün kartı/sayfası: "2. ürüne %50" rozeti — yalnızca otomatik kampanyalar)
```

### Filament — `app/Filament/Resources/`
```
PromotionResource.php    (tip seçimine göre dinamik form: action_config alanları, koşul repeater'ı,
                          öncelik/birleşebilirlik bölümü, canlı "örnek sepet" önizleme aksiyonu,
                          kullanım istatistikleri)
PromotionResource/RelationManagers/{Coupons,Redemptions}RelationManager.php
CouponResource.php       (arama, toplu üretim aksiyonu, CSV dışa aktarma, pasifleştirme)
CustomerGroupResource.php + CustomerGroupPricesRelationManager.php (varyant fiyat içe aktarma CSV)
Widgets/PromotionPerformanceWidget.php (indirim toplamı, kullanım, sipariş başı ort.)
Pages/PromotionSimulator.php (seçilen ürünler + müşteri grubu → motor çıktısı; yanlış kurgu tespiti)
```

---

## 6. Sıralı uygulama adımları

### 6.1 Temel
- [ ] `PromotionSettings` (spatie settings): `max_coupons_per_order` (1), `coupon_rate_limit_per_minute` (10), `coupon_failures_before_challenge` (5), `best_for_customer_selection` (true), `reservation_timeout_minutes` (60), `return_coupon_on_refund` (false)
- [ ] Migration'lar: `customer_groups`, `customer_group_prices`, `promotions`, `promotion_conditions`, `coupons`, `coupon_batches`, `promotion_redemptions`, `order_adjustments`, `coupon_attempts`
- [ ] `customers.customer_group_id` FK (Faz 9 sütunu) + varsayılan "Perakende" grubu seeder
- [ ] Modeller, enum'lar, factory'ler (her action_type için factory state)

### 6.2 Motor (önce testler — TDD)
- [ ] DTO'lar: `CartContext`, `CartLineContext`, `WorkingCart`, `AdjustmentSet`, `PromotionResult`
- [ ] Faz 4 `PriceResolver`'ını dekore eden `CustomerGroupPriceResolver` (min_quantity kademeli)
- [ ] `Condition` sınıfları + `ConditionRegistry`
- [ ] `PromotionAction` sınıfları + registry (her biri için birim testleri önce)
- [ ] `DiscountAllocator` (KDV oranı karışık sepet testleriyle)
- [ ] `CombinationResolver` (§4.3 tüm senaryolar)
- [ ] `PromotionEngine` + `CalculatePromotionsAction`
- [ ] Aktif kampanya cache'i + invalidation (model observer → `Cache::tags('promotions')->flush()`)

### 6.3 Sepet/checkout entegrasyonu
- [ ] `BuildCartContextAction` (Faz 6 sepet modeli → DTO)
- [ ] `PromotionCartAdjustment` ile Faz 6 `CartPricer`'a motoru bağla (`CartAdjustment` listesine kayıt); kargo hesabından sonra `shipping` hedefi
- [ ] `ApplyCouponAction`, `RemoveCouponAction`, `CouponForm`, `PromotionSummary`
- [ ] `CouponRateLimiter` (§9) + `coupon_attempts` kaydı + eşik sonrası Turnstile
- [ ] `PlaceOrderAction` içinde yeniden hesap + `ReservePromotionUsageAction` (lockForUpdate)
- [ ] `order_adjustments` yazımı; sipariş PDF/e-postasında indirim satırları (Faz 8/12)
- [ ] `ConfirmUsageOnPaymentReceived`, `ReleaseUsageOnOrderCancelled`, `ReleaseStaleReservationsJob` (zamanlama)
- [ ] Kısmi iadede satır payına düşen indirimin iade tutarından düşülmesi (Faz 8 RMA ile)

### 6.4 Yönetim paneli
- [ ] `PromotionResource` dinamik form + `ValidActionConfig`
- [ ] `CouponResource` + `GenerateCouponBatchAction` (kuyrukta, 10.000+ kod) + CSV dışa aktarma
- [ ] `CustomerGroupResource` + fiyat CSV içe aktarma
- [ ] `PromotionSimulator` sayfası
- [ ] `PromotionPerformanceWidget`
- [ ] Aktivite kaydı (kim, hangi kampanyayı, hangi alanı değiştirdi)

### 6.5 Önyüz
- [ ] `ProductPromotionBadge` (tema bölümü olarak)
- [ ] Kampanya koşulları sayfası/modalı (`description` alanı) — koşulların açıkça duyurulması (🔎 Ticari Reklam ve Haksız Ticari Uygulamalar Yönetmeliği)
- [ ] Faz 13 ile: otomatik kampanyalı ürünlerde "son 30 günün en düşük fiyatı" gösterimi kararı (§10 açık soru 4)

### 6.6 Kapanış
- [ ] Pest testleri yeşil, Pint/Larastan temiz, mutasyon testi motor için (`pest --mutate`, hedef %80+)
- [ ] Güvenlik incelemesi (§9)
- [ ] ARCHITECTURE.md'ye motor diyagramı; DECISIONS.md'ye "hazır paket yerine kendi motorumuz" ve "en iyi seçim" kararları; SECURITY.md kupon limitleri; CHANGELOG, PLAN güncellemesi

---

## 7. Pest test planı

**Unit — `tests/Unit/Promotion/`** (DB'siz, saf DTO ile; dataset'ler yoğun)
- `percentage_off`: 3 × 129,90 ₺ %15 → satır bazlı 58,46 ₺ (birim bazlı yuvarlamayla farkı gösteren regresyon testi).
- `fixed_amount_off` cart: 100 ₺ indirim, %20 ve %10 KDV'li iki satıra oransal dağıtım; toplam tam 100,00 ₺ (kuruş kaybı yok); her satırın KDV'si yeniden doğru.
- Clamp: 50 ₺'lik sepete 100 ₺ kupon → indirim 50 ₺, toplam 0, negatif yok.
- `max_discount_amount` sınırı.
- `buy_x_get_y` 3 al 2 öde: farklı fiyatlı varyantlarla en ucuz bedava; 7 birimde 2 bedava; tekrar eden gruplar.
- `nth_item_discount` 2. ürüne %50: tek adet → indirim yok; 4 adet → 2 birim.
- `tiered_discount`: eşik altı/eşit/üstü.
- `free_shipping`: kargo ücreti kadar; yöntem kısıtı.
- `fixed_price`: liste fiyatı sabit fiyattan düşükse uygulanmaz.
- `applies_to_sale_items=false`: indirimli satır kapsam dışı.
- KDV hariç mod (bayi grubu): indirim net üzerinden, KDV sonra.
- Para birimi uyuşmazlığı → `CurrencyMismatchException`.
- **Birleşebilirlik:** stackable+stackable toplanır; exclusive vs yığın → büyük olan seçilir; `exclusive_in_group` aynı grupta tek; `stop_further`; eşitlikte priority, sonra id (determinizm); kupon exclusive ama otomatik kampanya daha iyi → kupon `not_combinable` sebebiyle reddedilir.
- Koşullar: her `Condition` için geçer/geçmez + doğru `RejectionReason`.
- `CouponCodeNormalizer`: `" yaz2026 "` → `YAZ2026`; Türkçe `i` → `I` (locale bağımsız `mb_strtoupper` tuzağı testi).
- `GenerateCouponBatchAction`: belirsiz karakter yok (0/O/1/I/L), istenen sayıda benzersiz kod.
- Özellik tabanlı test (dataset ile rastgele sepetler): her durumda `0 ≤ indirim ≤ ara toplam`, `Σ satır payları = toplam indirim`.

**Feature — `tests/Feature/Promotion/`**
- Kupon uygula/kaldır akışı; süresi dolmuş, henüz başlamamış, pasif, limit dolmuş, min. tutar altı, müşteri grubu dışı.
- Var olmayan kod ile uygun olmayan kod (başka müşteriye özel) **aynı genel mesajı** alır.
- Rate limit: 11. deneme 429; eşikten sonra Turnstile gerekir; başarılı uygulama sayacı sıfırlamaz (brute-force kaçışı yok).
- Eşzamanlılık: tek kullanımlık kupon iki paralel `PlaceOrderAction`'da yalnızca birine uygulanır (iki ayrı DB bağlantısı veya `lockForUpdate` testi; MySQL test DB — K-010).
- Müşteri başı limit: aynı müşteri 2. siparişte reddedilir; misafir e-posta hash'iyle limit.
- Ödeme başarısız → `released`, kupon tekrar kullanılabilir; zaman aşımı job'ı.
- Sipariş sonrası kampanya silinir → `order_adjustments` ve sipariş toplamı değişmez.
- İstemci tarafı manipülasyonu: Livewire'dan indirim tutarı/fiyat gönderilse bile sunucu hesabı kullanılır.
- Filament: Editor rolü kampanya oluşturabilir, Support rolü göremez; geçersiz `action_config` reddedilir.
- Müşteri grubu fiyatı: bayi girişinde grup fiyatı, misafirde liste fiyatı; `min_quantity` kademesi.

**Arch**
- `App\Domain\Promotion\Engine` → `Illuminate\Support\Facades\DB`, `Cache`, Eloquent model kullanmaz (saflık).
- Motor içinde `float` dönüş tipi/`round()` kullanılmaz (arch kuralı: `->not->toUse('round')` benzeri kontrol).

---

## 8. Kabul kriterleri

- [ ] Yönetici panelden yüzde/sabit/ücretsiz kargo kuponu ve 4 otomatik kampanya tipini (kategori indirimi, X al Y öde, 2. ürüne %50, kademeli) kod yazmadan tanımlayabiliyor.
- [ ] Sepet çekmecesi, checkout özeti ve sipariş kaydı **aynı** indirim tutarını gösteriyor (tek motor).
- [ ] Karışık KDV oranlı sepette indirim satırlara kuruş kaybı olmadan dağıtılıyor; KDV yeniden doğru hesaplanıyor.
- [ ] Öncelik/birleşebilirlik kuralları belgelendiği gibi çalışıyor; simülatörde sonucu açıklayan "neden uygulandı/uygulanmadı" listesi görünüyor.
- [ ] Tek kullanımlık kupon eşzamanlı siparişlerde bir kez kullanılabiliyor; ödeme başarısızlığında serbest kalıyor.
- [ ] Kupon denemeleri rate limit'li; var olmayan kod bilgisi sızdırılmıyor; kötüye kullanım admin'e bildiriliyor.
- [ ] Müşteri grubu fiyatı (açıksa) kampanyalardan önce uygulanıyor.
- [ ] Sipariş kaydındaki indirimler kampanya değişikliklerinden etkilenmiyor.
- [ ] Motor birim testleri ve mutasyon skoru hedefte; `composer check` temiz.

---

## 9. Güvenlik notları

**Kupon brute-force**
- Rate limit katmanları (SECURITY.md'deki 10/dk/oturum'a ek): 10/dk/oturum, 30/saat/IP, 20/saat/müşteri; `RateLimiter::for('coupon')` çoklu `Limit` dizisi.
- 5 başarısız denemeden sonra Turnstile; 50 başarısız/saat/IP → geçici blok + `CouponAbuseDetectedAdminNotice`.
- Kodlar yeterli entropi: tek kullanımlık toplu kodlar en az 10 karakter, 32 karakterli alfabe (~50 bit); halka açık kampanya kodları (YAZ2026) zaten tahmin edilebilir kabul edilir, değerleri buna göre ayarlanır.
- Hata mesajı: var olmayan / pasif / kişiye özel başka müşterinin kuponu → aynı "Kupon geçersiz veya bu sepete uygulanamıyor." Ayrıntılı sebep (min. tutar) yalnızca kod geçerli ve müşteriye açıksa.
- `coupon_attempts`'te kod düz değil hash'li; IP hash'li; 30 gün saklama.

**Fiyat/indirim bütünlüğü**
- İndirim her zaman sunucuda yeniden hesaplanır; Livewire public özellikleri (`$couponCode` dışında) `#[Locked]`.
- `PlaceOrderAction`'da sepetteki eski hesap değil, transaction içindeki yeni hesap esas alınır; fark varsa müşteriye "fiyatlar güncellendi" gösterilir.
- Limit kontrolü + sayaç artışı tek transaction'da `lockForUpdate` ile (yarış durumu / çift harcama).

**IDOR / yetki**
- Kişiye özel kupon (`coupons.customer_id`) yalnızca o müşterinin oturumunda geçerli; misafirde reddedilir.
- `customer_group_id` hiçbir müşteri formunda fillable değil; grup ataması yalnızca panelden `ManageCustomers` yetkisiyle.
- Filament: `PromotionPolicy`, `CouponPolicy`; toplu kod CSV'si yalnızca yetkili kullanıcıya, imzalı süreli indirme.
- Simülatör sayfası gerçek müşteri verisi göstermez.

**Kötüye kullanım**
- "İlk sipariş" kuponu: müşteri + e-posta hash + (isteğe bağlı) teslimat adresi/telefon hash eşleşmesiyle kontrol (çoklu hesapla tekrar kullanım).
- Kupon kodları URL'de paylaşılabilir (`?kupon=YAZ2026` → sepete uygula) ama otomatik uygulama da aynı rate limit'e tabi.

---

## 10. Mevzuat notları (🔎 hepsi doğrulanacak)

- İndirim duyurularında indirim öncesi fiyatın gösterimi ve **son 30 günün en düşük fiyatı** kuralı (Fiyat Etiketi Yönetmeliği) → Faz 4 `variant_price_history` (Faz 13 genişletir) ile. Kategori çapında otomatik kampanyaların ürün sayfasında "indirimli fiyat" olarak gösterilmesi bu kurala tabi olabilir; kişiye özel kuponların tabi olmayabileceği değerlendirilmeli.
- Kampanya koşulları, süresi ve stok sınırı (varsa) tüketiciye açıkça bildirilmeli (Ticari Reklam ve Haksız Ticari Uygulamalar Yönetmeliği).
- Kişiye özel kupon e-posta/SMS ile gönderiliyorsa ticari elektronik ileti sayılır → İYS izni (Faz 13).
- Hediye çekinin vergi/fatura boyutu ve kullanım süresi → mali müşavir.

---

## 11. Açık sorular

1. Birleşebilirlikte **"müşteri lehine en iyi seçim"** mi, yoksa yalnızca **öncelik sırası** mı? (Öneri: en iyi seçim, ayarla kapatılabilir.)
2. Sepette aynı anda en fazla kaç kupon? (Öneri: 1.)
3. Kademeli indirim eşiği, otomatik satır indirimleri **sonrası** tutarla mı karşılaştırılsın? (Öneri: sonrası — müşteriye daha az sürpriz, yönetici için daha güvenli.)
4. Otomatik kategori kampanyaları ürün sayfasında üstü çizili fiyat olarak mı gösterilecek (→ 30 gün kuralı), yoksa yalnızca sepette mi uygulanacak?
5. İade edilen siparişte kupon kullanım hakkı geri verilsin mi?
6. Bayi/toptan modülü ilk sürümde gerekli mi, yoksa yalnızca altyapı mı hazırlansın?
7. "2. ürüne %50" kampanyasında hangi birim indirimli olur: en ucuz (mağaza lehine, yaygın uygulama) mı, sıralı mı?
8. Hediye çeki ilk yayına girecek mi? (Öneri: hayır; şema hazır, Faz 18 sonrası.)
