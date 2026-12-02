# Faz 8 — Sipariş Yönetimi: Uygulama Planı

> Üst plan: [PLAN.md](../PLAN.md) → Faz 8 · Önceki: [faz-06-sepet-checkout.md](faz-06-sepet-checkout.md), [faz-07-odeme.md](faz-07-odeme.md)
> Güvenlik: [SECURITY.md](../SECURITY.md) · Mimari ilke 3 ve 4 (snapshot; transaction + kilit)

---

## 1. Amaç ve kapsam

Oluşturulmuş ve (çoğunlukla) ödenmiş siparişin yaşam döngüsünü yönetmek:

- **Sipariş durum makinesi**: izinli geçişler, koruma koşulları (guard), aktör kontrolü, durum geçmişi, yan etkiler (stok, iade, bildirim) — çekirdeği Faz 6'da oluşturuldu, burada tamamlanır.
- Sipariş numarası biçiminin (Faz 6) yönetimi, aranabilirliği ve önek ayarı.
- **Admin sipariş ekranı** (Filament): liste, filtre, arama, toplu işlem, iç not, durum geçmişi, ödeme/iade/kargo sekmeleri.
- **Kargo**: gönderi kaydı, takip numarası, takip linki, müşteriye bildirim; kargo firması entegrasyonu için arayüz (entegrasyonların kendisi ileride).
- **Belgeler**: sipariş özeti / proforma ve paketleme (sevk) fişi PDF'i; e-Arşiv/e-Fatura için `InvoiceProvider` arayüzü (entegrasyon ileride).
- **İade/değişim talepleri (RMA)**: cayma hakkı süresi, talep → onay → teslim alma → iade.
- **Stok**: iptalde ve iade tesliminde stok iadesi (transaction + satır kilidi), `stock_movements` kaydı.
- Misafir sipariş takibi (sipariş no + e-posta).

**Kapsam dışı:** Müşteri hesabındaki sipariş geçmişi sayfaları (Faz 9 — bu fazın Action/Policy'lerini kullanır), e-posta/SMS şablonları (Faz 12 — bu faz olayları yayınlar), gerçek kargo firması ve e-Fatura entegrasyonları (ayrı alt faz/ileride).

---

## 2. Sipariş durum makinesi

### 2.1 Durumlar — `App\Domain\Order\Enums\OrderStatus`

| Durum | Etiket | Açıklama |
|---|---|---|
| `pending_payment` | Ödeme bekleniyor | Kart ödemesi tamamlanmadı veya havale bekleniyor (stok rezerve) |
| `confirmed` | Onaylandı | Ödeme alındı **veya** kapıda ödeme siparişi kabul edildi (PLAN.md'deki "ödendi"; COD'u da kapsadığı için ödeme bilgisi `payment_status`'ta) |
| `on_hold` | İncelemede | Tutar uyuşmazlığı, şüpheli işlem, stok sorunu, geç ödeme incelemesi |
| `preparing` | Hazırlanıyor | Paketleniyor |
| `shipped` | Kargoda | En az bir gönderi kargoya verildi |
| `delivered` | Teslim edildi | Cayma hakkı süresi başlar |
| `cancelled` | İptal edildi | Son durum (tek istisna: geç ödeme ile yeniden onay) |
| `refunded` | İade edildi | Tamamı iade edildi; son durum |

Ödeme durumu ayrıdır (`orders.payment_status`, Faz 7): kısmi iadeler sipariş durumunu değiştirmez, `payment_status = partially_refunded` olur.

### 2.2 Geçiş tablosu

| Kimden → Kime | İzinli aktör | Koruma (guard) | Yan etki (listener / Action içi) |
|---|---|---|---|
| ∅ → `pending_payment` | system | — (PlaceOrder) | — |
| ∅ → `confirmed` | system | Ödeme yöntemi COD | Rezervasyon `committed` |
| `pending_payment` → `confirmed` | gateway, admin (havale onayı) | `payment_status = paid` | Rezervasyon `committed` (Faz 7) |
| `pending_payment` → `cancelled` | customer, admin, system (süre doldu) | Devam eden ödeme yok (Faz 7 §6.5) | Rezervasyonu serbest bırak |
| `pending_payment` → `on_hold` | gateway, system | `payment.needs_review` | Admin bildirimi |
| `confirmed` → `preparing` | admin | — | — |
| `confirmed` → `on_hold` | admin, system | — | — |
| `confirmed` → `cancelled` | admin; customer (ayar açıksa) | Kargoya verilmemiş | Stok iadesi; ödendiyse iade başlat (otomatik/onaylı, §5.4) |
| `on_hold` → `confirmed` | admin | `payment_status ∈ {paid, cod_pending}` | — |
| `on_hold` → `cancelled` | admin | — | Stok iadesi; ödendiyse iade |
| `preparing` → `shipped` | admin, system (kargo entegrasyonu) | En az bir `shipment` ve takip no | Müşteri bildirimi |
| `preparing` → `on_hold` / `cancelled` | admin | Kargoya verilmemiş | Stok iadesi; ödendiyse iade |
| `shipped` → `delivered` | admin, system | — | COD ise ödeme `paid`; `return_window_ends_at` hesapla |
| `shipped` → `cancelled` | admin | Gönderi iade döndü (teslim edilemedi) | Stok iadesi (koşula göre), ödendiyse iade |
| `delivered` → `refunded` | system | Tüm satırlar iade edildi ve ödeme tamamen iade | — |
| `cancelled` → `confirmed` | system | Yalnızca `late_payment` sebebi, stok yeniden ayrıldı (Faz 7 §6.5) | Rezervasyon yeniden |

Tanımlı olmayan her geçiş `InvalidOrderTransition` fırlatır.

### 2.3 Uygulama
- `OrderStatus::transitions(): array<string, list<OrderStatus>>` tek kaynak; `canTransitionTo()`, `label()`, `color()` (Filament rozeti), `isFinal()`.
- `OrderTransitions` sınıfı: her geçiş için `actors` ve `guard(Order): ?string` (hata mesajı) tanımı.
- `TransitionOrderStatusAction::execute(Order $order, OrderStatus $to, Actor $actor, ?string $reason, array $meta = [])`:
  1. Transaction; `orders` satırı `lockForUpdate` (kilitten sonra durum **yeniden okunur**).
  2. Geçiş + aktör + guard kontrolü.
  3. `status` ve ilgili zaman damgası (`confirmed_at`, `shipped_at`, `delivered_at`, `cancelled_at`).
  4. `order_status_histories` kaydı (from, to, actor, reason, meta).
  5. Senkron yan etkiler (stok) aynı transaction içinde ilgili Action ile.
  6. `afterCommit`: `OrderStatusChanged` + özel olay (`OrderShipped` vb.); bildirim ve harici çağrılar (iade API'si) kuyruktaki listener'larda.
- Paket kullanımı: `spatie/laravel-model-states` yerine **kendi enum + Action** (az bağımlılık, tablo zaten basit). Açık soru 1.
- `Actor` DTO: `type` (`customer|admin|system|gateway`), `id`, `ip`.

---

## 3. Veri modeli

Faz 6'da oluşturulan tablolar: `orders`, `order_items`, `order_addresses`, `order_agreements`, `order_status_histories`, `order_number_sequences`, `stock_reservations`. Faz 7: `payments`, `refunds` vb. Bu fazda **eklenenler**:

### 3.1 `orders` tablosuna ek kolonlar (yeni migration)
| Kolon | Tip | Not |
|---|---|---|
| confirmed_at, shipped_at, delivered_at | timestamp nullable | (`paid_at`, `cancelled_at` Faz 6'da) |
| cancel_reason | string(32) nullable | `CancelReason`: `customer_request`, `payment_timeout`, `out_of_stock`, `fraud_suspected`, `undeliverable`, `admin_other` |
| return_window_ends_at | timestamp nullable | delivered_at + cayma süresi |
| admin_flag | string(16) nullable | Görsel işaret (ör. `priority`, `gift`) |
| | | index(status, payment_status), index(placed_at), fulltext veya index(customer_name) — arama (§4.3) |

### 3.2 `order_notes`
| Kolon | Tip | Not |
|---|---|---|
| order_id | FK → orders, cascadeOnDelete | index(order_id, created_at) |
| user_id | FK nullable → users, nullOnDelete | Yazan admin |
| body | text | max 2000 |
| is_customer_visible | boolean default false | true ise müşteri sipariş sayfasında görür ve bildirim gider |

### 3.3 `shipments`
| Kolon | Tip | Not |
|---|---|---|
| order_id | FK → orders, cascadeOnDelete | index |
| carrier | string(32) | `Carrier` enum: `yurtici`, `aras`, `mng`, `surat`, `hepsijet`, `ptt`, `other` |
| carrier_name | string(100) nullable | `other` için |
| tracking_number | string(64) nullable | index(carrier, tracking_number) |
| tracking_url | string(500) nullable | Firma şablonundan üretilir veya elle girilir |
| status | string(16) | `ShipmentStatus`: `pending`, `shipped`, `in_transit`, `delivered`, `returned`, `failed` |
| desi, weight_grams | unsignedInteger nullable | |
| shipping_cost | unsignedBigInteger nullable | Mağazanın ödediği gerçek maliyet (kârlılık raporu için) |
| cod_amount | unsignedBigInteger nullable | Kapıda tahsil edilecek |
| provider_shipment_id | string(128) nullable | Entegrasyon sonrası |
| shipped_at, delivered_at | timestamp nullable | |
| meta | json nullable | |

**`shipment_items`** — kısmi gönderi
| Kolon | Tip | Not |
|---|---|---|
| shipment_id | FK → shipments, cascadeOnDelete | |
| order_item_id | FK → order_items, cascadeOnDelete | |
| quantity | unsignedSmallInteger | Σ ≤ order_items.quantity (Action'da kilitle doğrulanır) |
| | | unique(shipment_id, order_item_id) |

**`shipment_events`** (entegrasyon geldiğinde dolacak; şimdilik manuel durum değişiklikleri)
| shipment_id FK · status · description string(500) · occurred_at · source (`manual`/`carrier`) |

### 3.4 Belgeler — `order_documents`
| Kolon | Tip | Not |
|---|---|---|
| order_id | FK → orders, restrictOnDelete | |
| type | string(24) | `proforma`, `packing_slip`, `invoice`, `e_archive_invoice`, `e_invoice`, `credit_note` |
| number | string(64) nullable | Resmî fatura no (entegratörden) |
| disk, path | string | **Public olmayan disk** (`local`/özel S3) |
| provider | string(32) nullable | `parasut`, `logo`, … (ileride) |
| provider_document_id | string(128) nullable | ETTN/UUID vb. |
| status | string(16) | `generated`, `issued`, `cancelled`, `failed` |
| issued_at | timestamp nullable | |
| content_hash | char(64) | |
| | | unique(order_id, type, number) |

### 3.5 RMA — `return_requests`
| Kolon | Tip | Not |
|---|---|---|
| number | string(32) unique | `{prefix}-R-{YYYY}-{NNNNN}` (ayrı sayaç: `order_number_sequences` prefix `{prefix}-R`) |
| order_id | FK → orders, restrictOnDelete | index |
| customer_id | FK nullable → customers | Misafirde null (K-012) |
| type | string(16) | `refund` (cayma/iade), `exchange` (değişim) |
| status | string(16) | `ReturnStatus`: `requested`, `approved`, `rejected`, `in_transit`, `received`, `refunded`, `exchanged`, `closed` |
| reason | string(32) | `ReturnReason`: `withdrawal` (cayma hakkı), `defective`, `wrong_item`, `damaged_in_shipping`, `not_as_described`, `other` |
| customer_note | string(1000) nullable | |
| admin_note | string(1000) nullable | |
| return_carrier | string(32) nullable | |
| return_code | string(64) nullable | Anlaşmalı kargo iade kodu |
| refund_amount | unsignedBigInteger nullable | Onaylanan tutar |
| refund_shipping | boolean default false | Kargo ücreti de iade edilecek mi (cayma hakkında yasal kural — Açık soru) |
| refund_id | FK nullable → refunds | Faz 7 |
| requested_at, approved_at, received_at, closed_at | timestamp nullable | |

**`return_request_items`**
| return_request_id FK cascade · order_item_id FK · quantity · reason nullable · condition (`ReturnItemCondition`: `unopened`, `sellable`, `damaged`) nullable · restock boolean default false · unit_refund_amount unsignedBigInteger nullable |

**`return_request_media`** — müşteri fotoğrafları `spatie/laravel-medialibrary` ile, `return_request` modeline koleksiyon (özel disk, MIME doğrulamalı, max 5 × 5 MB).

### 3.6 Ayarlar — `app/Settings/OrderSettings.php` (grup `order`)
| Alan | Varsayılan | Not |
|---|---|---|
| `customer_can_cancel_statuses` | `['pending_payment','confirmed']` | |
| `auto_refund_on_cancel` | false | true ise iptalde kartlı ödeme otomatik iade edilir; false ise admin iptal ekranında seçer |
| `return_window_days` | 14 | Cayma süresi (Mesafeli Sözleşmeler Yönetmeliği — kesin kurallar **doğrulanacak**) |
| `returns_enabled`, `exchanges_enabled` | true / false | |
| `non_returnable_category_ids` | [] | Kişiye özel üretilen ürünler (ör. isim yazılı tesbih) — yasal istisna **doğrulanacak** |
| `carrier_tracking_url_templates` | `{ "yurtici": "...{tracking}..." }` | Firmaların takip URL biçimleri **doğrulanacak**; admin düzenleyebilir |
| `order_prefix` | `config('store.order_prefix')` | Admin'den değiştirilebilir önek (Açık soru 2); `Store::orderPrefix()` önce ayarı okur |

---

## 4. Dosya listesi

### 4.1 Domain — `app/Domain/Order`
```
Enums/OrderStatus.php                 # (Faz 6'da) + transitions(), label(), color()
Enums/CancelReason.php, ShipmentStatus.php, Carrier.php, DocumentType.php,
      ReturnStatus.php, ReturnReason.php, ReturnType.php, ReturnItemCondition.php, ActorType.php
Data/Actor.php
Data/ShipmentData.php
Data/ReturnRequestData.php
StateMachine/OrderTransitions.php     # aktör + guard tanımları
Exceptions/InvalidOrderTransition.php, ShipmentQuantityExceeded.php, ReturnNotAllowed.php
Models/OrderNote.php, Shipment.php, ShipmentItem.php, ShipmentEvent.php, OrderDocument.php,
       ReturnRequest.php, ReturnRequestItem.php
Actions/TransitionOrderStatusAction.php          # (Faz 6 çekirdek) tamamlanır
Actions/CancelOrderAction.php                    # geçiş + stok iadesi + iade kararı
Actions/StartPreparingOrderAction.php
Actions/CreateShipmentAction.php                 # kısmi gönderi, takip URL'si, shipped geçişi
Actions/UpdateShipmentStatusAction.php           # manuel / entegrasyon
Actions/MarkOrderDeliveredAction.php             # COD tahsilat → Faz 7 MarkPaymentSucceeded
Actions/AddOrderNoteAction.php
Actions/UpdateOrderShippingAddressAction.php     # yalnızca kargoya verilmeden; history + activity log
Actions/RestockOrderItemsAction.php              # kilitli stok iadesi + stock_movements
Actions/GenerateOrderDocumentAction.php          # proforma / packing slip PDF
Actions/IssueInvoiceAction.php                   # InvoiceProvider üzerinden (ileride)
Actions/Returns/CreateReturnRequestAction.php
Actions/Returns/ApproveReturnRequestAction.php
Actions/Returns/RejectReturnRequestAction.php
Actions/Returns/ReceiveReturnAction.php          # ürün depoya ulaştı: koşul, restock
Actions/Returns/RefundReturnAction.php           # Faz 7 RefundPaymentAction'ı çağırır
Actions/BulkTransitionOrdersAction.php           # toplu işlem: tek tek, her biri kendi transaction'ında
Actions/LookupGuestOrderAction.php
Actions/ExportOrdersAction.php                   # CSV (kuyrukta, özel diske)
Contracts/CarrierIntegration.php                 # createShipment(), track(), cancel() — ileride
Contracts/InvoiceProvider.php                    # issue(), cancel(), download() — ileride
Carriers/ManualCarrier.php                       # takip URL şablonu, entegrasyonsuz
Invoices/NullInvoiceProvider.php                 # entegrasyon yokken "proforma" üretir
Events/OrderStatusChanged.php, OrderConfirmed.php, OrderShipped.php, OrderDelivered.php,
       OrderCancelled.php, OrderNoteAdded.php, ReturnRequested.php, ReturnApproved.php,
       ReturnRejected.php, ReturnReceived.php, ReturnRefunded.php
Listeners/RefundCancelledOrderPayment.php        # kuyrukta; auto_refund ayarına göre
Listeners/MarkCodPaidOnDelivery.php
Listeners/LogOrderActivity.php                   # spatie activitylog
Listeners/SyncOrderWithRefund.php                # Faz 7 RefundCompleted → payment_status, gerekirse refunded geçişi
Jobs/GenerateOrderDocumentJob.php
Policies/OrderPolicy.php                         # (Faz 6) genişletilir
Policies/ReturnRequestPolicy.php, ShipmentPolicy.php, OrderDocumentPolicy.php
```

### 4.2 Filament (admin)
```
app/Filament/Resources/OrderResource.php
  Pages/ListOrders.php            # sekmeler: Tümü, Ödeme bekleyen, Hazırlanacak, Kargoda, İncelemede, İptal/İade
  Pages/ViewOrder.php             # infolist: özet, satırlar, adresler, fatura bilgisi, sözleşmeler
  RelationManagers/StatusHistoryRelationManager.php
  RelationManagers/NotesRelationManager.php
  RelationManagers/PaymentsRelationManager.php   # Faz 7 PaymentResource ile ortak bileşen
  RelationManagers/ShipmentsRelationManager.php
  RelationManagers/DocumentsRelationManager.php
  RelationManagers/ReturnRequestsRelationManager.php
  Actions/TransitionStatusAction.php  # yalnızca izinli geçişleri gösterir (OrderTransitions'tan)
  Actions/CreateShipmentAction.php
  Actions/RefundAction.php            # ManagePayments
  Actions/PrintPackingSlipAction.php
app/Filament/Resources/ReturnRequestResource.php
app/Filament/Pages/OrderSettingsPage.php
app/Filament/Widgets/OrdersOverview.php, PendingActionsWidget.php   # Faz 3 dashboard'a
```
Filament aksiyonları yalnızca Domain Action'larını çağırır; doğrulama kuralları FormRequest'lerle ortak kural sınıflarından (`ShipmentRules`, `ReturnRules`).

### 4.3 Önyüz ve HTTP
```
app/Http/Controllers/Order/GuestOrderLookupController.php   # /siparis-takip
app/Http/Controllers/Order/OrderDocumentController.php      # imzalı/yetkili PDF indirme (stream, özel disk)
app/Http/Requests/Order/GuestOrderLookupRequest.php
app/Http/Requests/Order/CreateReturnRequestRequest.php
app/Http/Requests/Order/CancelOrderRequest.php              # müşteri iptali
app/Livewire/Order/OrderDetail.php                          # misafir + üye ortak (Faz 9 hesap sayfası da kullanır)
app/Livewire/Order/ReturnRequestForm.php
resources/views/pdf/proforma.blade.php, packing-slip.blade.php   # tema bağımsız, mağaza logosu ayarlardan
themes/sade/views/orders/*.blade.php
```

**Arama:** Sipariş no (tam/ön ek), e-posta, telefon (normalize), müşteri adı, takip no. MySQL'de `customer_name` için `FULLTEXT` veya `LIKE 'x%'`; büyük hacimde Scout (Faz 15).

---

## 5. Temel akışlar

### 5.1 Hazırlama ve kargo
1. Admin "Hazırlanıyor" → `StartPreparingOrderAction` (`confirmed → preparing`). Toplu: seçili siparişler `BulkTransitionOrdersAction` ile **her biri ayrı transaction**; başarısızlar raporlanır (ör. arada müşteri iptal etmiş).
2. "Kargoya ver" → `CreateShipmentAction`: firma, takip no, satır/adet (varsayılan tümü). Transaction: `orders` + ilgili `order_items` kilidi; gönderilen adet toplamı ≤ sipariş adedi − iade edilen; `tracking_url` şablondan; tüm satırlar gönderildiyse veya ilk gönderide (ayar) `preparing → shipped`.
3. `OrderShipped` → müşteriye e-posta/SMS (Faz 12) — takip linkiyle.
4. Teslim: admin veya (ileride) kargo entegrasyonu `MarkOrderDeliveredAction` → `delivered`, `return_window_ends_at`; COD ise `MarkCodPaidOnDelivery` → Faz 7 `MarkPaymentSucceededAction` (tutar = `grand_total`, aktör admin).

### 5.2 Durum geçmişi
Her geçiş `order_status_histories`'e; admin ekranında zaman çizelgesi (durum, aktör adı, sebep, not). Kişisel veri `meta`'ya yazılmaz. Kritik admin işlemleri (iptal, iade, adres değişikliği, toplu işlem) ayrıca `activity_log`'a.

### 5.3 Notlar
`AddOrderNoteAction`: iç not (yalnızca admin) veya müşteriye görünür not (`OrderNoteAdded` → bildirim). XSS: düz metin saklanır, Blade `{{ }}` ile gösterilir, `nl2br(e())`.

### 5.4 İptal (`CancelOrderAction`)
```
1. Yetki: müşteri (kendi siparişi, izinli durumda) veya admin (ManageOrders).
2. Transaction:
   a. orders lockForUpdate → TransitionOrderStatus(..., cancelled, reason).
   b. Stok: rezervasyon active ise ReleaseStockReservationAction; committed ise RestockOrderItemsAction
      (gönderilmiş ve geri dönmemiş adetler hariç). Varyantlar id ASC kilitlenir; stock_movements(order_cancelled).
3. afterCommit:
   - Ödeme `paid` ise: auto_refund_on_cancel=true veya admin "iade et" seçtiyse → RefundPaymentAction (kuyrukta,
     Faz 7 §7); değilse sipariş "iade bekleniyor" işaretiyle listede görünür.
   - OrderCancelled olayı (bildirim).
```
Müşteri iptali için ek rate limit (5/saat/kullanıcı) ve onay ekranı.

### 5.5 İade/değişim (RMA)
| Adım | Aktör | Kontrol |
|---|---|---|
| Talep (`CreateReturnRequestAction`) | müşteri | Sipariş `delivered`; `now <= return_window_ends_at` (cayma; kusurlu ürün için süre kuralı ayrı — **doğrulanacak**); ürün iade edilemez kategoride değil; adet ≤ teslim edilen − önceki talepler (kilitle). Fotoğraf isteğe bağlı. |
| Onay / ret | admin | Onayda iade kargo kodu, iade edilecek tutar önerisi (satır `line_total` oranında; kupon dağıtımı `discount_amount`'ta zaten satıra işlenmiş) |
| Teslim alındı (`ReceiveReturnAction`) | admin | Satır koşulu; `restock = true` olanlar `RestockOrderItemsAction` (kilit + `stock_movements(return_received)`) |
| İade (`RefundReturnAction`) | admin (ManagePayments) | Faz 7 `RefundPaymentAction` (kısmi), `order_items.refunded_quantity` artışı, tüm satırlar iade edildiyse `delivered → refunded` |
| Değişim | admin | İlk sürümde: iade + yeni sipariş manuel (Açık soru 6) |

Durum geçişleri `ReturnStatus::transitions()` ile aynı desende korunur.

### 5.6 Belgeler
- **Proforma / sipariş özeti PDF** ve **paketleme fişi**: `GenerateOrderDocumentJob` kuyrukta üretir, özel diske yazar, `order_documents` kaydı. İndirme `OrderDocumentController` → `OrderDocumentPolicy` + `Storage::download` (doğrudan public URL yok).
- PDF kütüphanesi: Açık soru 3 (dompdf tabanlı saf PHP vs. headless Chromium tabanlı). Türkçe karakterler için gömülü font (ör. DejaVu/Noto) zorunlu.
- **Yasal fatura**: Türkiye'de internet satışlarında e-Arşiv/e-Fatura yükümlülüğü ve eşikleri **mali müşavir/GİB mevzuatından doğrulanacak**. Bu fazda üretilen PDF **resmî fatura değildir** ("Sipariş Özeti / Proforma" başlığı). `InvoiceProvider` arayüzü ve `NullInvoiceProvider` hazırlanır; entegratör (Paraşüt, Logo, Mikro vb.) ayrı alt fazda. Fatura bilgisi kaynağı: `order_addresses(billing)` snapshot'ı (bireysel: ad-soyad, isteğe bağlı TCKN; kurumsal: unvan, VKN, vergi dairesi, e-Fatura mükellefiyeti → e-Fatura/e-Arşiv ayrımı).

### 5.7 Misafir sipariş takibi
`/siparis-takip`: sipariş no + e-posta → `LookupGuestOrderAction` (sabit zamanlı karşılaştırma, bulunamadı/eşleşmedi için **aynı** mesaj) → imzalı, süreli (24 saat) sipariş detay URL'si e-postaya gönderilir **veya** doğrudan gösterilir (Açık soru 5). Rate limit 5/dk/IP + 20/saat/IP.

---

## 6. Eşzamanlılık

| Risk | Önlem |
|---|---|
| Admin "kargoya ver" ile müşteri "iptal" aynı anda | İkisi de `orders` satırını kilitler; ikinci işlem kilitten sonra durumu yeniden okur ve geçiş geçersizse `InvalidOrderTransition` (kullanıcıya anlaşılır mesaj). |
| Callback (ödendi) ile süre dolumu iptali | Faz 7 §6.5; aynı sipariş kilidi. |
| İki admin aynı siparişe gönderi oluşturur | Sipariş + satır kilidi, gönderilen adet toplamı kontrolü. |
| Çift iade (iptal listener'ı + admin elle) | Faz 7 `RefundPaymentAction` iade edilebilir tutarı kilit altında hesaplar; `refunds` bekleyen tutarı ayırır. Listener ayrıca `ShouldBeUnique` (order id). |
| Stok iadesi iki kez (iptal + RMA) | `RestockOrderItemsAction` satır başına iade edilmiş adedi (`order_items.restocked_quantity` — yeni kolon) kilit altında kontrol eder; iade edilebilir = gönderilmemiş + geri teslim alınmış − önceden iade edilen. |
| Toplu işlemde uzun kilit | Her sipariş ayrı kısa transaction; toplu işlem kuyrukta (50+ sipariş). |
| Deadlock | Sabit kilit sırası: `payments` → `orders` → `order_items` (id ASC) → `product_variants` (id ASC). Faz 7 ile aynı sıra. |

`order_items`'a eklenecek: `shipped_quantity`, `restocked_quantity` (unsignedSmallInteger default 0) — gönderi ve stok iadesi hesaplarını sorgusuz ve kilit altında tutarlı kılar.

---

## 7. Güvenlik

- **Yetki (Policy):**
  - `OrderPolicy`: `viewAny`/`view` → `ViewOrders` veya sahibi (`user_id`) veya geçerli misafir erişim token'ı/imzalı URL; `transition`, `addNote`, `createShipment`, `updateAddress` → `ManageOrders`; `refund` → `ManagePayments`; müşteri `cancel` → sahibi + izinli durum.
  - `ReturnRequestPolicy`: müşteri yalnızca kendi siparişi için oluşturur/görür; admin `ManageOrders`.
  - `OrderDocumentPolicy`: proforma sahibi ve admin; paketleme fişi yalnızca admin.
- **IDOR:** URL'lerde sipariş id'si değil `number` + policy; misafirde imzalı URL. RMA ve belge rotaları da aynı.
- **Değişmezlik:** Sipariş satırları, tutarları ve sözleşmeler sipariş sonrası düzenlenemez (model `updating` koruması tutar/snapshot kolonlarında); düzeltme = iptal + yeni sipariş veya kısmi iade. Yalnızca kargoya verilmeden teslimat adresi değişebilir (history + activity log; fatura adresi değişmez).
- **Silme yok:** Siparişler silinmez (yasal saklama süresi — **doğrulanacak**); Filament'te `DeleteAction` kapalı. KVKK silme taleplerinde (Faz 9/13) kişisel alanlar anonimleştirilir, mali kayıtlar kalır.
- **Dosyalar:** PDF ve RMA fotoğrafları özel diskte; yüklemede MIME + uzantı + boyut kontrolü, SVG kapalı.
- **Rate limit:** misafir takip (5/dk/IP), müşteri iptal (5/saat), RMA oluşturma (5/gün/sipariş), PDF indirme (30/dk/kullanıcı).
- **CSV dışa aktarma:** Yalnızca `ViewOrders` + `ViewCustomers`; kuyrukta üretilir, özel diskte, süreli imzalı link; CSV enjeksiyonuna karşı `=`, `+`, `-`, `@` ile başlayan hücreler kaçırılır.
- **Loglama:** Admin işlemleri activity log'da (kim, ne, hangi sipariş); adres/telefon/TCKN log'a yazılmaz.

---

## 8. Uygulama adımları

### 8.1 Durum makinesi
- [ ] `OrderStatus` geçiş tablosu, etiketler, renkler; `OrderTransitions` (aktör + guard)
- [ ] `TransitionOrderStatusAction` tamamlanması (kilit, guard, zaman damgaları, history, afterCommit olaylar)
- [ ] `Actor` DTO ve Livewire/Filament/gateway/system aktör çözümü
- [ ] `OrderStatusChanged` ve özel olaylar; `LogOrderActivity` listener
- [ ] Geçiş tablosunun tamamını kapsayan veri sağlayıcılı (dataset) Pest testi

### 8.2 Şema eklemeleri
- [ ] `orders` ek kolonlar; `order_items.shipped_quantity`, `restocked_quantity`
- [ ] `order_notes`, `shipments`, `shipment_items`, `shipment_events`, `order_documents`, `return_requests`, `return_request_items` migration + modeller
- [ ] `OrderSettings` + settings migration + `OrderSettingsPage`; `Store::orderPrefix()` ayar → config katmanı

### 8.3 Admin sipariş ekranı
- [ ] `OrderResource` liste: sekmeler, filtreler (durum, ödeme durumu, yöntem, tarih aralığı, il, kargo firması, notu olan), arama, varsayılan sıralama `placed_at desc`, eager loading (N+1 yok)
- [ ] `ViewOrder`: özet, satırlar, adresler (bireysel/kurumsal), sözleşmeler (salt okunur + hash), ödemeler/iadeler, gönderiler, belgeler, geçmiş zaman çizelgesi
- [ ] Geçiş aksiyonları (yalnızca izinli olanlar görünür), iptal modalı (sebep + iade seçimi)
- [ ] Not ekleme (iç / müşteriye görünür)
- [ ] Toplu işlemler: hazırlanıyor yap, paketleme fişi yazdır (birleşik PDF), CSV dışa aktar
- [ ] Teslimat adresi düzenleme (kargoya verilmeden)
- [ ] Dashboard widget'ları (bekleyen işler, günlük sipariş/ciro)

### 8.4 Kargo
- [ ] `Carrier` enum, takip URL şablonları (doğrulanacak), `ManualCarrier`
- [ ] `CreateShipmentAction` (kısmi gönderi), `UpdateShipmentStatusAction`, `MarkOrderDeliveredAction`
- [ ] `CarrierIntegration` arayüzü (entegrasyonlar ileride: Yurtiçi, Aras, MNG, Sürat, HepsiJet — API erişimi firmalarla sözleşme gerektirir)
- [ ] `MarkCodPaidOnDelivery` listener

### 8.5 İptal ve stok
- [ ] `CancelOrderAction`, `RestockOrderItemsAction`, `RefundCancelledOrderPayment` (ShouldQueue + ShouldBeUnique)
- [ ] Müşteri iptali (izinli durumlarda), `CancelOrderRequest`

### 8.6 Belgeler
- [ ] PDF kütüphanesi kararı (DECISIONS.md) ve kurulum
- [ ] Proforma ve paketleme fişi şablonları (Türkçe font, mağaza logosu, satıcı bilgileri `LegalSettings`'ten)
- [ ] `GenerateOrderDocumentAction/Job`, `OrderDocumentController`, `OrderDocumentPolicy`
- [ ] `InvoiceProvider` arayüzü + `NullInvoiceProvider`

### 8.7 RMA
- [ ] `ReturnStatus` geçişleri, RMA Action'ları, `ReturnRequestPolicy`
- [ ] Müşteri formu (`ReturnRequestForm`, fotoğraf yükleme) — misafir imzalı URL ile, üye Faz 9 hesabından
- [ ] `ReturnRequestResource` (onay, ret, teslim alma, iade)
- [ ] Cayma süresi ve iade edilemez kategori kuralları

### 8.8 Misafir takip
- [ ] `GuestOrderLookupController` + `LookupGuestOrderAction` + rate limit
- [ ] `OrderDetail` Livewire (misafir/üye ortak; Faz 9'da hesap sayfasına bağlanır)

### 8.9 Kapanış
- [ ] Pest testleri (§9) yeşil; `composer check` temiz
- [ ] Güvenlik incelemesi (IDOR, yetki matrisi, dosya erişimi, CSV enjeksiyonu)
- [ ] ARCHITECTURE.md veri modeli, SECURITY.md, DECISIONS.md, CHANGELOG.md, PLAN.md güncelle

---

## 9. Pest test planı

Ödeme gerektiren akışlarda Faz 7 `FakePaymentGateway` kullanılır; kuyruk testlerinde `Queue::fake()` / senkron sürücü; zaman için `travelTo`.

**Birim**
- `OrderStatus::canTransitionTo`: geçiş tablosunun **tümü** dataset ile (izinli → true, diğer tüm kombinasyonlar → false).
- `OrderTransitions` guard'ları: `preparing → shipped` gönderisiz reddedilir; `on_hold → confirmed` ödemesiz reddedilir.
- Takip URL şablonu üretimi; RMA iade tutarı önerisi (indirimli satırda oransal).
- CSV hücre kaçırma.

**Feature**
- Tam yaşam döngüsü (kart): pending_payment → confirmed (callback) → preparing → shipped (takip no) → delivered; her adımda history kaydı ve doğru olay bir kez.
- COD yaşam döngüsü: confirmed (cod_pending) → … → delivered → `payment_status = paid`.
- Geçersiz geçiş (`delivered → preparing`) → `InvalidOrderTransition`, durum değişmez.
- Aktör kontrolü: müşteri `confirmed → preparing` yapamaz; müşteri `preparing`'deki siparişi iptal edemez.
- **İptal + stok:** confirmed siparişi iptal → stok geri gelir, `stock_movements` kaydı, ödeme iadesi kuyruğa (auto_refund açık) / bekleyen iade işareti (kapalı).
- **Kısmi gönderi:** 3 adetlik satırda 2 gönderilir, sonra iptal → yalnızca 1 adet stoğa döner.
- **Çift stok iadesi önleme:** iptal sonrası RMA teslim alma aynı adedi ikinci kez stoğa eklemez.
- **Eşzamanlı iptal + kargoya verme** (iki bağlantı, `@group concurrency`): yalnızca biri başarılı.
- Toplu işlem: 3 siparişten biri arada iptal edilmiş → 2 başarılı, 1 raporlanan hata.
- RMA: süre içinde talep oluşturulur; süre dolunca (`travelTo`) reddedilir; iade edilemez kategori reddedilir; teslim alınan sağlam ürün stoğa döner, hasarlı dönmez; kısmi iade → `partially_refunded`; tüm satırlar iade → `refunded`.
- **IDOR:** başka müşterinin siparişini/PDF'ini/RMA'sını görmeye çalışmak 403/404; misafir imzasız URL 403; süresi dolmuş imza 403.
- Misafir takip: yanlış e-posta ile doğru no → genel hata mesajı (bilgi sızdırmaz); 6. deneme 429.
- Admin yetki matrisi: `Support` rolü sipariş görür ve durum değiştirir, iade yapamaz; `Editor` sipariş göremez.
- Snapshot değişmezliği: sipariş satırı tutarını güncelleme denemesi exception.
- Adres değişikliği: `shipped` sonrası reddedilir; öncesinde history + activity log oluşur.
- Belge: proforma PDF üretilir (içerikte sipariş no, Türkçe karakterler), public URL'den erişilemez.
- Filament: `OrderResource` listesi N+1 sorgu üretmez (`preventLazyLoading` açıkken render testi).

---

## 10. Kabul kriterleri

- [ ] Sipariş durumları yalnızca geçiş tablosundaki yollarla, izinli aktörlerce değişiyor; her değişiklik geçmişe ve (admin ise) aktivite kaydına yazılıyor.
- [ ] Admin siparişleri filtreleyip arayabiliyor, toplu işlem yapabiliyor, not ekleyebiliyor, geçmişi zaman çizelgesinde görebiliyor.
- [ ] Takip numarasıyla (kısmi) gönderi oluşturuluyor; müşteri takip linkini görüyor ve `OrderShipped` olayı yayınlanıyor.
- [ ] İptalde stok doğru ve tek kez iade ediliyor; ödenmiş siparişte iade akışı başlıyor.
- [ ] RMA uçtan uca (talep → onay → teslim alma → iade) çalışıyor, cayma süresi ve istisnalar uygulanıyor.
- [ ] Proforma ve paketleme fişi PDF'leri üretiliyor, yalnızca yetkililer indirebiliyor; resmî fatura entegrasyonu için arayüz hazır.
- [ ] Sipariş no `{prefix}-{YYYY}-{NNNNNN}` ile aranabiliyor; önek ayardan değiştirilebiliyor ve eski numaralar etkilenmiyor.
- [ ] Siparişler silinemiyor; snapshot ve tutarlar değiştirilemiyor.
- [ ] `composer check` temiz; güvenlik incelemesi kapatılmış.

---

## 11. Açık sorular

1. **Durum makinesi paketi:** Kendi enum + Action yeterli mi, yoksa `spatie/laravel-model-states` tercih edilsin mi? (Öneri: kendi çözümümüz.)
2. **Sipariş öneki** admin panelden değiştirilebilsin mi, yoksa yalnızca `.env` (`STORE_ORDER_PREFIX`) mi? Değişirse yıl sayacı yeni önek için sıfırdan başlar.
3. **PDF kütüphanesi:** Saf PHP (dompdf tabanlı; kurulumu kolay, CSS desteği sınırlı) mi, Chromium tabanlı (daha iyi çıktı, sunucuda Chrome/Node gerektirir) mi?
4. **e-Arşiv/e-Fatura:** Hangi entegratör? Yayına alma için zorunlu mu (mevzuat **doğrulanacak**)? Faz 18 öncesi tamamlanmalı mı?
5. **Misafir takip sonucu** doğrudan ekranda mı gösterilsin, yoksa e-postaya link mi gönderilsin (daha güvenli)?
6. **Değişim (exchange)** ilk sürümde otomatik mi (yeni sipariş + fiyat farkı), yoksa manuel mi?
7. **Cayma hakkında kargo ücreti** iadesi ve iade kargo ücretini kimin ödeyeceği; kusurlu ürün için süreler — Mesafeli Sözleşmeler Yönetmeliği'nden **doğrulanacak**.
8. **Kişiye özel üretilen tesbihler** (isim/özel sipariş) cayma hakkı istisnasına girer mi? Ürün düzeyinde işaret gerekiyor mu?
9. **Kargo entegrasyonu önceliği:** İlk anlaşılacak firma hangisi? (Takip URL biçimleri ve API erişimi firmadan **doğrulanacak**.)
10. **Sipariş kayıtlarının saklama süresi** (VUK/TTK ve KVKK) — Faz 13 ile birlikte **doğrulanacak**.
11. **Otomatik "tamamlandı" durumu** (cayma süresi bitince) raporlama için gerekli mi? Plan bunu durum yerine `return_window_ends_at` ile çözüyor.
