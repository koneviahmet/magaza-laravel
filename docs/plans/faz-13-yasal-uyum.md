# Faz 13 — Yasal Uyum (Türkiye): Uygulama Planı

> **Durum:** Taslak plan · **Bağımlılıklar:** Faz 2 (ayarlar, `Money`, aktivite kaydı), Faz 4 (ürün fiyatları, indirimli fiyat), Faz 6 (checkout onay adımı), Faz 8 (sipariş anı kopyalama, iptal/iade), Faz 9 (hesap silme, veri indirme), Faz 10 (kampanyalar — fiyat gösterimi), Faz 11 (çerez rızasına bağlı etiketler, bülten), Faz 12 (bildirimler — `ConsentChecker`, sözleşme e-postası).
> **Bağlantılı belgeler:** [PLAN.md](../PLAN.md) · [ARCHITECTURE.md](../ARCHITECTURE.md) · [SECURITY.md](../SECURITY.md)

> ## ⚠️ Önemli hukuki uyarı
> **Bu belge hukuki tavsiye değildir.** Yazılımın mevzuata uyum sağlayabilmesi için gereken **teknik altyapıyı** tanımlar. Metinlerin içeriği (aydınlatma metni, sözleşmeler, çerez politikası, iade koşulları), saklama süreleri, istisnalar ve yükümlülük eşikleri **mutlaka bir hukukçu tarafından** hazırlanmalı/onaylanmalı ve güncel resmi kaynaklarla (mevzuat.gov.tr, kvkk.gov.tr, ticaret.gov.tr, iys.org.tr, Resmî Gazete) doğrulanmalıdır. Mevzuat sık değişir; aşağıdaki madde numaraları, süreler ve eşikler plan yazıldığı tarihteki genel bilgiye dayanır.
> **🔎 Doğrulanacak** işareti: hukukçu/resmi kaynakla teyit edilmeden canlıya alınmayacak maddeler.

---

## 1. Amaç ve kapsam

Mağazanın Türkiye mevzuatına uyumu için gereken **sürümlü yasal metin yönetimi, rıza/izin kaydı, sipariş anı belge kopyası, çerez onayı, İYS entegrasyonu, fiyat geçmişi ve 30 gün en düşük fiyat gösterimi, ilgili kişi başvuru süreci ve saklama-imha** altyapısını kurmak. Tüm metinler panelden düzenlenebilir, site bazlıdır; yazılım metin içeriği üretmez, şablon ve yer tutucu sağlar.

### İlgili mevzuat (özet — 🔎 tamamı güncel hâliyle doğrulanacak)

| Mevzuat | Yazılıma etkisi |
|---|---|
| **6698 sayılı KVKK** | Aydınlatma yükümlülüğü (md. 10), açık rıza (md. 5/1) ve diğer işleme şartları (md. 5/2), yurt dışına aktarım (md. 9 — 2024 değişikliği 🔎), ilgili kişi hakları (md. 11), başvuruya yanıt süresi (md. 13 — 30 gün 🔎), veri güvenliği (md. 12) |
| Aydınlatma Yükümlülüğünün Yerine Getirilmesinde Uyulacak Usul ve Esaslar Hakkında Tebliğ | Aydınlatma metninin içeriği; açık rıza ile aynı metinde birleştirilmemesi 🔎 |
| Kişisel Verilerin Silinmesi, Yok Edilmesi veya Anonim Hale Getirilmesi Hakkında Yönetmelik | Saklama ve imha politikası, periyodik imha (en fazla 6 ay aralık 🔎), imha kayıtlarının saklanması 🔎 |
| Veri Sorumluları Sicili (VERBİS) Yönetmeliği | Kayıt yükümlülüğü eşikleri (çalışan sayısı / yıllık bilanço 🔎) — yazılım dışı, kontrol listesi maddesi |
| KVKK **Çerez Uygulamaları Hakkında Rehber** | Zorunlu olmayan çerezler için açık rıza; önceden işaretli kutu yok; "Kabul" ve "Reddet" eşit kolaylıkta 🔎 |
| **6502 sayılı TKHK** + **Mesafeli Sözleşmeler Yönetmeliği** (RG 27.11.2014/29188 ve değişiklikleri) | Ön bilgilendirme (içerik ve teyit), sözleşme kurulmadan önce onay, sözleşmenin kalıcı veri saklayıcısıyla iletilmesi, cayma hakkı 14 gün, istisnalar, iade süreleri, teslim süresi (en geç 30 gün 🔎), ödeme yükümlülüğü ifadesi 🔎 |
| **6563 sayılı Elektronik Ticaretin Düzenlenmesi Hakkında Kanun** + Ticari İletişim ve Ticari Elektronik İletiler Hakkında Yönetmelik | Ticari elektronik ileti için önceden onay, **İYS** kaydı, ret hakkı ve işleme süresi (3 iş günü 🔎), ileti içeriğinde gönderen kimliği ve ret yolu |
| Elektronik Ticarette Hizmet Sağlayıcı ve Aracı Hizmet Sağlayıcılar Hakkında Yönetmelik | Sitede tanıtıcı bilgiler (unvan, MERSİS no, adres, iletişim, meslek odası vb. 🔎), sipariş öncesi düzeltme imkânı, sipariş onayının gecikmeksizin iletilmesi |
| **ETBİS** (Elektronik Ticaret Bilgi Sistemi) kaydı | İşletme yükümlülüğü 🔎 — yazılım: footer'da ETBİS kaydı/karekod alanı |
| **Fiyat Etiketi Yönetmeliği** (ve indirimli satış değişiklikleri) | KDV dahil satış fiyatı gösterimi; indirimli satışta indirim öncesi fiyat ve **son 30 gün içindeki en düşük fiyat** 🔎; birim fiyat (uygulanabilir ürünlerde 🔎) |
| Ticari Reklam ve Haksız Ticari Uygulamalar Yönetmeliği | İndirim duyuruları, kampanya koşulları, "sınırlı stok" gibi ifadelerin doğruluğu 🔎 |
| VUK md. 253 / TTK md. 82 | Ticari defter ve belge saklama (5 / 10 yıl 🔎) — siparişlerin silinmemesi gerekçesi |
| 5651 sayılı Kanun | Trafik/erişim kayıtları — barındırma modeline göre yükümlülük 🔎 |

---

## 2. Paketler

| Paket | Karar | Gerekçe |
|---|---|---|
| Hazır çerez bandı paketleri (`spatie/laravel-cookie-consent`, `whitecube/laravel-cookie-consent`) | **Kullanılmaz (öneri)** | Spatie paketi tek "kabul" butonlu, kategori/Reddet yok; whitecube kategorili ama rıza kaydı/sürümleme ve İYS ile bağımız yok. Kendi küçük bileşenimiz (Alpine + Livewire) daha az bağımlılık, tam kontrol |
| Harici CMP (Cookiebot, OneTrust vb.) | **Opsiyonel driver** | Bazı siteler isteyebilir; `ConsentState` arayüzü bunu destekleyecek şekilde soyut |
| `barryvdh/laravel-dompdf` veya `spatie/laravel-pdf` (Browsershot) | **Faz 8 ile ortak karar** | Ön bilgilendirme formu + sözleşme PDF'i; Türkçe karakter için gömülü yazı tipi şart |
| `stevebauman/purify` (Faz 11) | Kullanılır | Yasal metin HTML'i temizleme |
| İYS API istemcisi | **Kendi istemcimiz** (`Http`) | Resmi PHP SDK yok/kısıtlı; OAuth2 token + izin ekleme/sorgulama uç noktaları; ya da SMS/e-posta sağlayıcısının İYS ara yüzü (açık soru) |

---

## 3. Veri modeli

```
legal_documents                 -- sürümlü yasal metinler
  id, type (enum: kvkk_privacy_notice, explicit_consent_text, cookie_policy, 
            distance_sales_contract, preliminary_information_form, return_policy,
            terms_of_use, membership_agreement, commercial_message_consent_text,
            data_retention_policy (iç belge), applicant_form (ilgili kişi başvuru formu)),
  locale, version (int, artan), title, body (HTML, purify'lı; yer tutucular içerebilir),
  summary_of_changes, status (draft, published, archived), published_at, published_by,
  content_hash (sha256 — değişmezlik kanıtı), timestamps
  unique(type, locale, version)
  -- Yayınlanmış sürüm DEĞİŞTİRİLEMEZ; düzenleme = yeni sürüm

consent_records                 -- rıza/izin ve aydınlatma kayıtları (değişmez, yalnız ekleme)
  id, subject_type/subject_id (Customer, nullable), subject_email_hash, subject_phone_hash,
  purpose (enum: explicit_consent_marketing_profiling, commercial_message_email,
           commercial_message_sms, commercial_message_call, cookies_analytics,
           cookies_marketing, cross_border_transfer, privacy_notice_acknowledged ...),
  action (granted, withdrawn), legal_document_id (gösterilen metin sürümü),
  source (registration, checkout, footer_newsletter, account_privacy, cookie_banner, iys_sync, admin),
  channel_recipient_masked, ip_hash, user_agent_hash, iys_status (pending, synced, failed, n/a),
  iys_reference (nullable), occurred_at, created_at
  index: (subject_type, subject_id, purpose), subject_email_hash, purpose

consent_states                  -- güncel durum (consent_records'tan türetilen hızlı okuma tablosu)
  id, subject_key (customer:{id} | email:{hash} | phone:{hash} | cookie:{uuid}),
  purpose, granted (bool), last_record_id, updated_at
  unique(subject_key, purpose)

cookie_consents (opsiyonel; consent_records'a purpose=cookies_* ile de yazılabilir)
  id, consent_uuid (çerezde tutulan anonim kimlik), categories (json: necessary, functional,
  analytics, marketing), policy_version, ip_hash, created_at, expires_at

cookie_definitions              -- çerez politikası tablosu kaynağı ve banner listesi
  id, name, provider, category, purpose (translatable), duration, is_first_party, timestamps

order_legal_documents           -- sipariş anı kopyası (değişmez)
  id, order_id, type (preliminary_information_form, distance_sales_contract, return_policy),
  legal_document_id (şablon sürümü), rendered_html (yer tutucular doldurulmuş tam metin),
  rendered_hash (sha256), pdf_path (private disk, opsiyonel), accepted_at, 
  accepted_ip_hash, accepted_user_agent_hash, sent_at (kalıcı veri saklayıcısıyla gönderim zamanı)
  unique(order_id, type)

variant_price_history           -- Faz 4'te oluşturulur (product_variant_id, price, sale_price,
                                -- effective_price, effective_from, user_id). Bu fazda GENİŞLETİLİR:
  + customer_group_id (nullable — null = perakende/genel), 
  + source (enum: manual, sale_window, campaign, import), + promotion_id (nullable),
  + effective_to (nullable — bir sonraki satırın effective_from'u; sorgu kolaylığı için denormalize)
  index: (product_variant_id, customer_group_id, effective_from)
  -- "price" alanı bu fazda effective_price'tır (müşterinin ödediği KDV dahil etkin fiyat)

data_subject_requests           -- KVKK md. 11 başvuruları (form, e-posta, KEP, yazılı)
  id, reference_no, customer_id (nullable), applicant_name, applicant_email,
  identity_verified_at, verification_method, request_type (info, access, correction, deletion,
  objection, third_party_disclosure, damages, other), details, channel (web_form, email, kep, postal),
  status (received, identity_pending, in_progress, answered, rejected), due_at (received + 30 gün 🔎),
  answered_at, response_summary, handled_by, attachments (private), timestamps

retention_rules                 -- saklama-imha politikası makine-okur hâli
  id, data_category (customers_inactive, contact_messages, consent_records, notification_logs,
  cart_data, access_logs, order_records ...), retention_period_days, legal_basis_note,
  action (delete, anonymize), is_active, timestamps

destruction_logs                -- periyodik imha kayıtları
  id, retention_rule_id, run_at, affected_count, method (delete/anonymize), executed_by (system/user), notes

LegalSettings (spatie settings grubu `legal`):
  company_title (ticari unvan), mersis_no, tax_office, tax_number, trade_registry_no,
  kep_address, registered_address, chamber (meslek odası), etbis_number / etbis_qr_path,
  data_controller_representative (nullable), kvkk_contact_email,
  withdrawal_period_days (14 — 🔎), delivery_max_days (30 — 🔎),
  return_shipping_paid_by (seller/customer), return_carrier_code,
  cookie_consent_expiry_days (öneri 180 🔎), show_lowest_price_30_days (CommerceSettings'te zaten var → orada kalır),
  iys_enabled, iys_brand_code, iys_integration (direct, via_sms_provider, none)
```

---

## 4. Tasarım ayrıntıları

### 4.1 Yasal metin yönetimi
- Panelde metin düzenle → **taslak** → önizleme (örnek siparişle yer tutucular dolu) → yayınla (yeni sürüm, `content_hash`). Yayınlanmış sürüm silinemez/değiştirilemez.
- Yer tutucular (beyaz liste): `{seller.title}`, `{seller.mersis}`, `{seller.address}`, `{seller.kep}`, `{buyer.name}`, `{buyer.address}`, `{order.number}`, `{order.date}`, `{order.items_table}`, `{order.total}`, `{order.shipping_cost}`, `{order.payment_method}`, `{order.delivery_estimate}`, `{withdrawal.period_days}`, `{withdrawal.form}`, `{return.address}` …
- Sistem sayfaları (Faz 11 `pages.is_system`) yasal metnin **yayındaki son sürümünü** gösterir; sayfa altında "Sürüm X, yürürlük tarihi".
- Başlangıç içerikleri: seeder **yalnızca boş başlıklı iskelet + "Hukukçu tarafından doldurulacak" uyarısı** koyar. Hazır yasal metin metni üretilmez (yanıltıcı/eksik metin riski). Faz 18'de firma bilgileriyle doldurulur.

### 4.2 KVKK aydınlatma ve açık rıza
- **Aydınlatma ≠ açık rıza:** Aydınlatma metni "okudum/bilgilendirildim" (veya yalnızca bağlantı ile sunum); açık rıza ise ayrı, **işaretsiz**, belirli konuya ilişkin, özgür iradeyle verilen onay. İkisi aynı onay kutusunda birleştirilmez 🔎.
- Açık rıza **hizmet şartına bağlanmaz**: sipariş/üyelik, pazarlama veya profil çıkarma rızası olmadan da tamamlanabilir.
- Hangi işlemenin hangi hukuki sebebe dayandığı (sözleşmenin ifası, hukuki yükümlülük, meşru menfaat, açık rıza) hukukçu tarafından **işleme envanteri**nde belirlenir; yazılım yalnızca açık rıza gerektiren amaçlar için onay kutusu gösterir.
- Gösterim yerleri: kayıt, checkout (misafir), bülten, iletişim formu, stok alarmı — her birinde ilgili aydınlatma metni bağlantısı ve gerekirse ayrı rıza kutusu.
- Her onay/ret `consent_records`'a **gösterilen metin sürümüyle** yazılır (ispat yükü veri sorumlusunda 🔎).
- Rıza geri çekme: Hesabım > Gizlilik merkezi (Faz 9 `PrivacyCenter`) her amacı ayrı gösterir; geri çekme verme kadar kolay.
- **Yurt dışına aktarım:** Yurt dışı sunuculu hizmetler (e-posta servisi, analitik, CDN, ödeme) için md. 9 kapsamı (yeterlilik kararı / standart sözleşme + Kurul'a bildirim / arızi aktarım) 🔎 — yazılım: `ThirdPartyProcessor` listesi panelde (ad, ülke, amaç, aktarım mekanizması) ve aydınlatma metnine yer tutucu.

### 4.3 Çerez onay bandı
- Kategoriler: **Zorunlu** (her zaman açık, kapatılamaz: oturum, CSRF, sepet, çerez tercihi), **İşlevsel** (opsiyonel: dil/tema hatırlama vb.), **Analitik**, **Pazarlama**.
- İlk ziyarette: zorunlu dışında **hiçbir çerez yazılmaz/betik yüklenmez**. Bant: "Tümünü kabul et", "Tümünü reddet" (eşit görünürlükte), "Tercihleri yönet" 🔎.
- Tercih kaydı: birinci taraf `cookie_consent` çerezi (uuid + kategoriler + politika sürümü, imzalı), sunucuda `cookie_consents` kaydı (ispat). Politika sürümü değişirse bant yeniden gösterilir.
- Tercihler footer'daki "Çerez ayarları" bağlantısıyla her zaman değiştirilebilir; geri çekmede ilgili çerezler silinmeye çalışılır (birinci taraf) ve betikler yüklenmez.
- Entegrasyon: `ConsentState` servisi (sunucu: istek çerezinden okur; istemci: `window.storeConsent` olayı) → Faz 11 `TrackingManager` + Google Consent Mode v2 `update`.
- Erişilebilirlik: klavye ile kullanılabilir, odak tuzağı yok, içerik okunabilir (WCAG 2.2 AA — Faz 5).
- Bant tam sayfa önbellek (Faz 15) ile uyumlu: bant istemci tarafında çerez okunarak gösterilir; HTML çereze göre değişmez.

### 4.4 Mesafeli satış: ön bilgilendirme ve sözleşme
- Checkout onay adımında (Faz 6) ödeme öncesi:
  1. **Ön Bilgilendirme Formu** — sipariş verisiyle doldurulmuş, sayfada okunabilir (kaydırılabilir kutu / açılır pencere); "Ön bilgilendirme formunu okudum ve onaylıyorum" kutusu 🔎.
  2. **Mesafeli Satış Sözleşmesi** — aynı şekilde, ayrı kutu 🔎.
  3. Sipariş butonu metni ödeme yükümlülüğünü açıkça belirtmeli (ör. "Siparişi onayla ve öde" — tam ifade 🔎).
- `PlaceOrderAction` transaction içinde `RecordOrderLegalDocumentsAction`: şablonun yayındaki sürümünü sipariş verisiyle **render eder**, `order_legal_documents`'a tam HTML + hash + kabul zamanı/IP hash yazar. Sonradan şablon değişse de siparişin metni değişmez (ARCHITECTURE ilke 3).
- Sipariş onayından sonra metinler **kalıcı veri saklayıcısıyla** (e-posta + PDF eki, Hesabım'dan indirilebilir) iletilir (Faz 12 `order.contract_copy`) 🔎; gönderim zamanı `sent_at`.
- Ön bilgilendirmede bulunması gerekenler (🔎 Yönetmelik md. 5 ile doğrulanacak): satıcı kimlik ve iletişim bilgileri, ürünün temel nitelikleri, tüm vergiler dahil toplam fiyat, teslim masrafları, ödeme ve teslimat bilgileri, teslim süresi, cayma hakkı koşulları ve kullanım yöntemi, cayma bildirimi için adres, cayma hakkı yoksa bu durum, şikâyet ve itiraz başvuru yolları (Tüketici Hakem Heyeti / Tüketici Mahkemesi). Yazılım bu alanların **verisini** sağlar; metin hukukçudan.
- Satır bazlı veriler: ürün adı, varyant, adet, birim fiyat (KDV dahil), indirimler (Faz 10 `order_adjustments`), kargo, toplam — `Money::format()`.

### 4.5 Cayma hakkı ve iade koşulları
- `return_policy` yasal metni + iade koşulları sistem sayfası.
- Ürün bazlı **cayma istisnası** bayrağı: `products.withdrawal_exempt_reason` (enum, nullable: `personalized` (kişiye özel üretilen — ör. isim işlemeli tesbih), `hygiene_sealed`, `perishable` …) 🔎 Yönetmelik md. 15 ile doğrulanacak. Ürün sayfasında ve ön bilgilendirmede otomatik uyarı; sepette karışık sepet için satır bazlı gösterim.
- Cayma süresi `LegalSettings::withdrawal_period_days` (14), başlangıcı **teslim tarihinden** (`shipments.delivered_at`) 🔎; Faz 8 RMA talebinde süre kontrolü sunucuda, süre dolmuşsa yine de talep kaydı alınır ama "süre dışı" işaretlenir (yönetici karar verir).
- Cayma bildirimi alındıktan sonra iade ödeme süresi (14 gün 🔎) için Faz 8 RMA'da `refund_due_at` ve panel uyarısı.
- Hesabım'da "cayma formu" (Yönetmelik ekindeki örnek form 🔎) — misafir için imzalı sipariş takip bağlantısı üzerinden.

### 4.6 Ticari elektronik ileti ve İYS
- İzin amaçları kanal bazlı: `commercial_message_email`, `commercial_message_sms`, `commercial_message_call`.
- İzin alınan yerler: kayıt, checkout, bülten (Faz 11), Hesabım. Kutu **işaretsiz**; metin ayrı (`commercial_message_consent_text`).
- Her izin/ret → `consent_records` → `SyncConsentToIysJob` (kuyruk): İYS'ye izin ekleme (alıcı, tip, kaynak, onay zamanı). Ret (e-postadaki tek tık, SMS RET, Hesabım) → İYS'ye ret bildirimi; ret talebi yasal süre içinde (3 iş günü 🔎) işlenir — yazılım anında işler.
- İYS'den **ters senkron**: alıcı İYS üzerinden (e-Devlet/İYS uygulaması) ret verdiyse — İYS'nin webhook/sorgu mekanizması ile günlük `PullIysConsentChangesJob` 🔎 (API kabiliyetleri İYS teknik belgesiyle doğrulanacak).
- **Gönderim anında kontrol:** Faz 12 `ConsentChecker::canSendMarketing()` → `consent_states` + (opsiyonel) gönderimden önce İYS sorgusu. Kayıt İYS'de yoksa izin **geçersiz kabul edilir** 🔎.
- Mevcut müşteri izinlerinin İYS'ye ilk aktarımı (Faz 18 göç senaryosu) için toplu yükleme komutu.
- Tacir/esnafa gönderilen iletilerde farklı kurallar 🔎 — kurumsal fatura müşterileri için ayrı değerlendirme (açık soru).
- İYS'ye kayıt yükümlülüğü ve eşikler (ileti sayısı) 🔎; marka kodu `LegalSettings::iys_brand_code`.

### 4.7 Fiyat etiketi: son 30 günün en düşük fiyatı
- **Kayıt:** Etkin satış fiyatını değiştiren her olay (`ProductPriceChanged`, indirimli fiyat başlangıç/bitişi — zamanlanmış job ile, ürün sayfasında görünen otomatik kampanya başlangıç/bitişi — Faz 10 kararına göre) Faz 4 `UpdateVariantPricingAction` / `catalog:refresh-scheduled` komutunun zaten yazdığı `variant_price_history`'ye (bu fazda `source`/`customer_group_id`/`effective_to` ile genişletilmiş) `RecordPriceHistoryAction` üzerinden yazılır: önceki kaydın `effective_to`'su kapanır, yenisi açılır. Aynı fiyat tekrar yazılmaz.
- **Hesap:** `LowestPriceInLast30DaysQuery::for(variant, group, at: indirimin başlangıcı)` → `[at - 30 gün, at)` aralığına **değen** tüm kayıtların `effective_price` minimumu. Referans noktası: indirimin başladığı an (indirim sürerken pencere kaymaz) 🔎 yorum doğrulanacak.
- **Gösterim kuralı** (`CommerceSettings::show_lowest_price_30_days`): Ürün "indirimli" gösteriliyorsa (üstü çizili fiyat veya "%X indirim" rozeti) yanında "Son 30 günün en düşük fiyatı: ₺…" gösterilir. Üstü çizili referans fiyat, 30 gün en düşük fiyattan yüksekse yanıltıcı olabilir → panelde **uyarı** (indirim öncesi fiyat olarak 30 gün en düşük fiyatın kullanılması gerektiği yorumu 🔎).
- Ürün 30 günden kısa süredir satıştaysa: mevcut tüm geçmişin minimumu + "satışa başlama tarihinden itibaren" notu 🔎.
- Varyant bazlı; listeleme sayfalarında da indirim gösteriliyorsa aynı bilgi (veya kategori kartında yalnızca ürün sayfasında — 🔎 hangi yüzeylerde zorunlu doğrulanacak).
- Performans: `variants.lowest_price_30d` ve `variants.lowest_price_30d_computed_at` denormalize alanları; fiyat değişiminde ve gece job'ında yenilenir; okuma sorgusuz.
- **Kampanya motoru ile etkileşim:** Kişiye özel kuponlar ve sepet aşamasında uygulanan, üründe duyurulmayan indirimler fiyat geçmişine yazılmaz; ürün sayfasında indirimli fiyat olarak gösterilen otomatik kampanyalar (`promotions.target=line`, rozetli) **yazılır** (`source=campaign`) — sınır 🔎 doğrulanacak (Faz 10 açık soru 4).
- KDV dahil gösterim (`prices_include_vat`) ve müşteri grubu (bayi) fiyatlarının ayrı geçmişi.

### 4.8 Satıcı tanıtıcı bilgileri ve diğer zorunlu görünür bilgiler
- Footer/İletişim sayfası bileşeni `<x-legal::seller-info />`: unvan, MERSİS, vergi dairesi/no, adres, telefon, e-posta, KEP, meslek odası 🔎, ETBİS karekodu/numarası 🔎.
- Siparişten önce **giriş hatalarını düzeltme** imkânı: checkout özetinde adres/ürün/adet düzenleme bağlantıları (Hizmet Sağlayıcı Yönetmeliği 🔎).
- Sipariş onayı "gecikmeksizin" iletilir (Faz 12 `order.placed` kritik kuyruk).
- Kurulum sihirbazı (Faz 17) ve canlıya alma kontrol listesi (Faz 18): bu alanlar boşsa **yayına alma engellenir** (`store:legal-check` komutu).

### 4.9 İlgili kişi başvuruları (KVKK md. 11/13)
- Web formu (`/kvkk-basvuru`): başvuru türü, açıklama, iletişim; kimlik doğrulama: üye ise oturum + şifre onayı; değilse e-posta doğrulama + gerekirse manuel kimlik teyidi (yazılı/KEP başvurusu alternatifleri 🔎 Veri Sorumlusuna Başvuru Usul ve Esasları Hakkında Tebliğ).
- `data_subject_requests` kaydı, referans numarası, `due_at` = +30 gün; panelde süre yaklaşınca uyarı (Faz 12 admin bildirimi).
- Faz 9 self-servis veri indirme/silme bu kayıtlarla ilişkilendirilir (denetim izi).

### 4.10 Saklama ve imha
- `retention_rules` panelden yönetilir; varsayılanlar **hukukçu onayına kadar pasif** (yanlış silme geri alınamaz).
- `RunPeriodicDestructionJob` (zamanlanmış; aralık ≤ 6 ay 🔎, öneri aylık): her kural için silme/anonimleştirme, `destruction_logs` kaydı.
- Siparişler ve fatura verileri yasal saklama süresi dolmadan silinmez; süre sonunda müşteri kişisel alanları anonimleştirilir, finansal toplamlar istatistik için kalır.
- Rıza kayıtları ispat amacıyla ilişki bitiminden sonra da (zamanaşımı süresi 🔎) saklanır.

---

## 5. Dosya listesi

### Domain — `app/Domain/Legal/` (yeni domain klasörü; ARCHITECTURE.md'ye eklenecek)
```
Models/LegalDocument.php, ConsentRecord.php, ConsentState.php, CookieConsent.php,
       CookieDefinition.php, OrderLegalDocument.php, DataSubjectRequest.php,
       RetentionRule.php, DestructionLog.php, ThirdPartyProcessor.php
Enums/LegalDocumentType.php, ConsentPurpose.php, ConsentAction.php, ConsentSource.php,
      CookieCategory.php, DataSubjectRequestType.php, DataSubjectRequestStatus.php,
      WithdrawalExemptReason.php, IysStatus.php
Data/ConsentData.php, RenderedLegalDocument.php, CookiePreferences.php
Actions/PublishLegalDocumentAction.php       (yeni sürüm, hash, eski sürüm archived)
Actions/RenderLegalDocumentAction.php        (yer tutucu → değer; beyaz liste; escape)
Actions/RecordOrderLegalDocumentsAction.php  (PlaceOrderAction içinden)
Actions/GenerateOrderLegalPdfAction.php
Actions/RecordConsentAction.php              (consent_records + consent_states güncelle, event)
Actions/WithdrawConsentAction.php
Actions/SaveCookiePreferencesAction.php
Actions/SubmitDataSubjectRequestAction.php, AnswerDataSubjectRequestAction.php
Actions/RecordPriceHistoryAction.php
Actions/RecalculateLowestPricesAction.php
Actions/RunDestructionRuleAction.php
Actions/CheckLegalReadinessAction.php        (store:legal-check)
Queries/LowestPriceInLast30DaysQuery.php
Services/ConsentStateService.php             (Faz 11 TrackingManager, Faz 12 ConsentChecker implementasyonu)
Services/DatabaseConsentChecker.php          (implements App\Domain\Notification\Contracts\ConsentChecker)
Iys/IysClient.php (OAuth2 token cache, izin ekle/sorgula), Iys/IysConsentPayload.php,
Iys/Contracts/IysGateway.php, Iys/DirectIysGateway.php, Iys/ViaSmsProviderIysGateway.php, Iys/NullIysGateway.php
Events/LegalDocumentPublished.php, ConsentGranted.php, ConsentWithdrawn.php,
       CookiePreferencesSaved.php, DataSubjectRequestReceived.php, DataSubjectRequestDueSoon.php,
       PriceHistoryRecorded.php
Listeners/SyncConsentToIys.php, RecordPriceHistoryOnPriceChange.php,
          RecordPriceHistoryOnSaleWindow.php, RecordPriceHistoryOnCampaignWindow.php,
          WithdrawConsentsOnCustomerAnonymized.php (Faz 9)
Jobs/SyncConsentToIysJob.php, PullIysConsentChangesJob.php, RecalculateLowestPricesJob.php (gece),
     ApplyScheduledPriceWindowsJob.php (yalnızca Faz 10 kampanya pencereleri; ürün indirim pencereleri Faz 4 komutunda),
     RunPeriodicDestructionJob.php, NotifyDueDataSubjectRequestsJob.php
Console/LegalCheckCommand.php (store:legal-check), IysBulkUploadCommand.php
```

### Policies
```
LegalDocumentPolicy.php (yayın: yalnızca Admin/SuperAdmin — yeni izin: Permissions::ManageLegal önerilir)
ConsentRecordPolicy.php (görüntüleme: ViewCustomers; değiştirme: YOK — kayıtlar değişmez)
DataSubjectRequestPolicy.php (yeni izin: Permissions::ManageDataRequests)
RetentionRulePolicy.php (SuperAdmin)
OrderLegalDocumentPolicy.php (müşteri: yalnızca kendi siparişi; admin: ViewOrders)
```
> `App\Support\Auth\Permissions` enum'una `ManageLegal`, `ManageDataRequests` eklenmesi ve `Roles::permissions()` güncellemesi (Admin'e, Support'a yalnızca görüntüleme) — uygulama aşamasında.

### Notifications (Faz 12 altyapısıyla)
```
OrderContractCopyNotification.php (PDF/HTML ek)
DataSubjectRequestReceivedNotification.php (başvurana: referans no)
DataSubjectRequestAnsweredNotification.php
DataSubjectRequestDueSoonAdminNotification.php
LegalDocumentUpdatedNotice.php (önemli değişiklikte üyelere bilgilendirme — opsiyonel 🔎)
IysSyncFailedAdminNotification.php
```

### HTTP / Görünüm
```
Controllers/Legal/LegalDocumentController.php   (/kvkk-aydinlatma-metni, /cerez-politikasi, /mesafeli-satis-sozlesmesi (şablon), /iade-kosullari …)
Controllers/Legal/OrderLegalDocumentController.php (Hesabım ve imzalı misafir bağlantısıyla sipariş belgeleri)
Controllers/Legal/CookiePreferencesController.php (POST — CSRF'li)
Controllers/Legal/DataSubjectRequestController.php
View/Components/Legal/{SellerInfo,CookieBanner,ConsentCheckbox,LowestPriceNotice,WithdrawalExemptNotice}.php
resources/views/legal/pdf/*.blade.php (gömülü Türkçe font)
```

### Livewire
```
app/Livewire/Legal/CookieBanner.php + CookiePreferencesModal.php (Alpine ağırlıklı; sunucuya yalnızca kayıt)
app/Livewire/Checkout/LegalConsents.php (ön bilgilendirme + sözleşme görüntüleme/onay — Faz 6 onay adımı)
app/Livewire/Account/ConsentManager.php (Faz 9 PrivacyCenter içinde)
app/Livewire/Legal/DataSubjectRequestForm.php
app/Livewire/Account/WithdrawalRequestForm.php (Faz 8 RMA'ya bağlanır)
```

### Filament
```
LegalDocumentResource.php (sürüm listesi, diff görünümü, önizleme, yayınla; yayındaki sürüm salt okunur)
ConsentRecordResource.php (salt okunur, filtre: amaç/kaynak/İYS durumu; maskeli alıcı; CSV dışa aktarma)
CookieDefinitionResource.php
DataSubjectRequestResource.php (süre sayacı, yanıt kaydı, ek dosyalar private)
RetentionRuleResource.php + DestructionLogResource.php
ThirdPartyProcessorResource.php
Pages/LegalSettingsPage.php (satıcı bilgileri, İYS, cayma/teslim süreleri)
Pages/LegalReadinessPage.php (store:legal-check sonucu: eksik metin/bilgi listesi)
ProductResource eklentisi: cayma istisnası alanı, `variant_price_history` relation manager'ı (Faz 4'te varsa genişletilir) + 30 gün en düşük fiyat göstergesi
```

---

## 6. Sıralı uygulama adımları

### 6.1 Ön koşul — hukuki girdiler (yazılım dışı, paralel yürütülür)
- [ ] Hukukçudan: işleme envanteri, aydınlatma metni(leri), açık rıza metinleri, çerez politikası, ön bilgilendirme formu ve mesafeli satış sözleşmesi şablonu (yer tutucu listesiyle), iade koşulları, üyelik sözleşmesi, ticari ileti onay metni, saklama-imha politikası
- [ ] VERBİS kayıt gerekliliği değerlendirmesi 🔎
- [ ] ETBİS kaydı 🔎
- [ ] İYS'ye hizmet sağlayıcı kaydı ve entegrasyon yöntemi (doğrudan API / SMS sağlayıcısı) 🔎
- [ ] Yurt dışı aktarım envanteri (servis sağlayıcılar) ve md. 9 mekanizması 🔎

### 6.2 Veri katmanı ve ayarlar
- [ ] Migration'lar: `legal_documents`, `consent_records`, `consent_states`, `cookie_consents`, `cookie_definitions`, `order_legal_documents`, `variant_price_history` genişletme (Faz 4 tablosu), `data_subject_requests`, `retention_rules`, `destruction_logs`, `third_party_processors`; `products.withdrawal_exempt_reason`; `variants.lowest_price_30d*`
- [ ] `LegalSettings` + settings migration
- [ ] `Permissions` enum'una yeni izinler + rol eşlemesi + seeder
- [ ] Modeller (consent/legal kayıtlarında `update`/`delete` engelleyen model olayları — değişmezlik)

### 6.3 Yasal metin yönetimi
- [ ] `PublishLegalDocumentAction`, `RenderLegalDocumentAction` (beyaz liste yer tutucu)
- [ ] `LegalDocumentResource` (taslak/önizleme/yayın/sürüm karşılaştırma)
- [ ] Sistem sayfalarına bağlama (Faz 11), "sürüm/yürürlük tarihi" gösterimi
- [ ] İskelet seeder (içerik yok, uyarı metni)
- [ ] `<x-legal::seller-info />` + footer entegrasyonu (iki tema)

### 6.4 Rıza ve çerez
- [ ] `RecordConsentAction`, `WithdrawConsentAction`, `ConsentStateService`
- [ ] Faz 9 kayıt, Faz 6 checkout, Faz 11 bülten/iletişim formlarına `ConsentCheckbox` bileşeni
- [ ] `CookieBanner` + tercih modalı + imzalı tercih çerezi + sunucu kaydı
- [ ] Faz 11 `TrackingManager` ve Consent Mode v2 bağlantısı; Faz 12 `DatabaseConsentChecker` bağlaması (`DenyAllConsentChecker` yerine)
- [ ] `ConsentManager` (Hesabım)
- [ ] `CookieDefinitionResource` + çerez politikası sayfasına otomatik tablo

### 6.5 Mesafeli satış
- [ ] Checkout `LegalConsents` bileşeni (iki ayrı onay; buton metni ayarı)
- [ ] `RecordOrderLegalDocumentsAction` → `PlaceOrderAction` transaction'ına ekle
- [ ] PDF üretimi + Faz 12 `OrderContractCopyNotification`
- [ ] Hesabım/misafir bağlantısıyla belge görüntüleme (`OrderLegalDocumentPolicy`)
- [ ] Cayma istisnası alanı + ürün/sepet/ön bilgilendirme uyarıları
- [ ] Faz 8 RMA: cayma süresi kontrolü, iade ödeme son tarihi, cayma formu

### 6.6 İYS
- [ ] `IysGateway` arayüzü + `NullIysGateway` (varsayılan) + seçilen implementasyon
- [ ] `SyncConsentToIysJob` (yeniden deneme, idempotency), `PullIysConsentChangesJob`
- [ ] Faz 12 unsubscribe ve SMS RET akışlarının `WithdrawConsentAction`'a bağlanması
- [ ] Toplu yükleme komutu
- [ ] Sandbox/test ortamında uçtan uca deneme 🔎

### 6.7 Fiyat geçmişi ve 30 gün kuralı
- [ ] `RecordPriceHistoryAction` + dinleyiciler (manuel değişim, indirim penceresi, kampanya penceresi)
- [ ] İndirim pencereleri: Faz 4 `catalog:refresh-scheduled` komutunun geçmiş kaydı yazdığını doğrula; yalnızca kampanya penceresi (Faz 10) için `ApplyScheduledPriceWindowsJob` ekle
- [ ] `LowestPriceInLast30DaysQuery` + denormalize alan + gece job'ı
- [ ] `<x-legal::lowest-price-notice />` — ürün sayfası, (karara göre) liste kartları; iki tema
- [ ] Panelde yanıltıcı referans fiyat uyarısı
- [ ] Mevcut ürünler için başlangıç geçmişi (kurulum anındaki fiyatlar, `source=import`)

### 6.8 Başvurular, saklama-imha
- [ ] `DataSubjectRequestForm` + Resource + süre bildirimleri
- [ ] `RetentionRuleResource` (varsayılan pasif) + `RunPeriodicDestructionJob` + `destruction_logs`
- [ ] Faz 9 anonimleştirme ve veri indirme ile ilişkilendirme

### 6.9 Hazırlık kontrolü ve kapanış
- [ ] `store:legal-check` + `LegalReadinessPage` (eksik satıcı bilgisi, yayınlanmamış zorunlu metin, İYS ayarı vb.)
- [ ] Pest testleri, Pint, Larastan
- [ ] Güvenlik incelemesi
- [ ] **Hukukçu incelemesi**: checkout akışı ekran görüntüleri, çerez bandı, metin sürümleri, e-posta örnekleri
- [ ] SECURITY.md (rıza kayıtlarının değişmezliği, PII), ARCHITECTURE.md (Legal domain'i), DECISIONS.md (kendi çerez bandı, İYS yöntemi), CHANGELOG, PLAN; SECURITY.md yayın öncesi listesine "store:legal-check temiz" maddesi

---

## 7. Pest test planı

**Unit**
- `RenderLegalDocumentAction`: tüm yer tutucular doldurulur; bilinmeyen yer tutucu hatası; değerlerde HTML escape; `{order.items_table}` `Money` biçimiyle.
- `LowestPriceInLast30DaysQuery` (dataset ağırlıklı):
  - 40 gün önce 100 ₺, 20 gün önce 80 ₺, 10 gün önce 120 ₺, bugün indirim 90 ₺ → en düşük **80 ₺**.
  - 31 gün önce bitmiş 70 ₺ kaydı pencereye değmiyorsa dahil edilmez; 31 gün önce başlayıp 29 gün önce biten kayıt **dahil** (pencereye değiyor).
  - Ürün 10 gündür satışta → tüm geçmişin minimumu + `partial_window=true`.
  - Referans an = indirim başlangıcı; indirim 15 gün sürdüğünde pencere kaymaz.
  - Müşteri grubu geçmişleri karışmaz.
- `RecordPriceHistoryAction`: aynı fiyat tekrar yazılmaz; önceki kayıt kapanır; kuruş hassasiyeti.
- `ConsentStateService`: son kayıt kazanır (granted → withdrawn → granted).
- Cayma süresi hesabı: teslim + 14 gün; hafta sonu/bayram etkisi yok (takvim günü 🔎).

**Feature**
- Yayınlanmış yasal metin güncellenemez/silinemez (model ve panel); yeni sürüm oluşur, hash değişir.
- Checkout: ön bilgilendirme ve sözleşme onayları olmadan sipariş oluşturulamaz (sunucu doğrulaması, istemci atlatması); sipariş sonrası `order_legal_documents` iki kayıt, gerçek sipariş verisiyle; şablon sonradan değişince sipariş belgesi aynı kalır (hash eşit).
- Sözleşme kopyası e-postası kuyrukta, PDF ekli (`Notification::fake` + ek kontrolü).
- Müşteri A, B'nin sipariş belgelerine erişemez (IDOR); misafir yalnızca imzalı bağlantıyla.
- Çerez: ilk ziyarette yanıt HTML'inde analitik/pazarlama betiği yok ve zorunlu dışı çerez set edilmez (`assertCookieMissing`); "Reddet" sonrası da yok; "Analitik kabul" sonrası yalnızca analitik; politika sürümü artınca bant yeniden çıkar; tercih kaydı DB'de.
- Rıza: kayıt formunda pazarlama kutusu varsayılan işaretsiz; işaretlenmeden kayıt mümkün (rıza hizmet şartı değil); `consent_records` metin sürümüyle yazılır; geri çekme sonrası Faz 12 pazarlama bildirimi gitmez.
- İYS: `Http::fake` ile izin ekleme isteği doğru gövde; hata → yeniden deneme → `failed` + admin bildirimi; ret talebi anında `consent_states`'e yansır (İYS senkronu beklenmeden gönderim durur).
- Fiyat etiketi: indirimli ürün sayfasında "son 30 günün en düşük fiyatı" görünür (`show_lowest_price_30_days=true`), indirimsiz üründe görünmez; ayar kapalıyken görünmez.
- Cayma istisnalı ürün sepette ve ön bilgilendirmede uyarı içerir; RMA'da süre dışı talep işaretlenir.
- KVKK başvurusu: referans no, `due_at` = +30 gün, 25. günde admin bildirimi (`travelTo`).
- İmha: pasif kural çalışmaz; aktif kural yalnızca kapsamındaki kayıtları siler ve `destruction_logs` yazar; siparişler kapsam dışı.
- `store:legal-check`: eksik MERSİS/ETBİS/metinde hata kodu döner.

**Arch**
- `App\Domain\Legal\Models\ConsentRecord` ve `OrderLegalDocument` üzerinde `update`/`delete` çağrısı yapan kod yok (arch kuralı + model olayı testi).

---

## 8. Güvenlik notları

- **Değişmezlik ve ispat:** `consent_records`, `order_legal_documents`, yayınlanmış `legal_documents` yalnızca ekleme; hash ile bütünlük; panelde düzenleme yok; aktivite kaydı.
- **PII minimizasyonu:** IP ve user agent hash'li (pepper'lı) saklanır — ispat için yeterlilik 🔎 (ham IP gerekip gerekmediği hukukçuyla); e-posta/telefon `consent_records`'ta hash + maske, düz değer müşteri kaydında.
- **IDOR:** Sipariş belgeleri, KVKK başvuruları ve ekleri Policy + private disk + imzalı süreli URL.
- **Başvuru sahteciliği:** Başkası adına veri talebi → kimlik doğrulama adımı olmadan veri **gönderilmez**; yanıt yalnızca doğrulanmış kanala.
- **Çerez tercihi kurcalama:** Tercih çerezi imzalı; sunucu kaydıyla eşleşme; geçersizse bant yeniden.
- **CSRF:** Çerez tercih kaydı, rıza ve başvuru formları CSRF'li; unsubscribe one-click POST istisnası imzalı token ile (Faz 12).
- **İYS kimlik bilgileri:** `.env`/şifreli ayar; token cache'te kısa ömürlü; loglarda yok.
- **Rate limit:** KVKK başvuru formu 3/saat/IP, çerez tercih kaydı 30/dk/IP.
- **Yanlış silme riski:** İmha kuralları varsayılan pasif; aktif etme SuperAdmin + onay diyaloğu + aktivite kaydı; kuru çalıştırma (dry-run) modu.

---

## 9. Kabul kriterleri

- [ ] Tüm zorunlu yasal metinler panelden sürümlü yönetiliyor; yayınlanmış sürüm değiştirilemiyor; sitede güncel sürüm ve yürürlük tarihi görünüyor.
- [ ] Aydınlatma ve açık rıza ayrı; pazarlama/ticari ileti kutuları işaretsiz; rıza olmadan üyelik ve sipariş mümkün.
- [ ] Çerez bandı: rıza öncesi zorunlu dışı çerez/betik yok (testle kanıtlı); Kabul/Reddet eşit; tercihler sonradan değiştirilebiliyor; kayıtlar tutuluyor.
- [ ] Checkout'ta ön bilgilendirme formu ve mesafeli satış sözleşmesi siparişe göre dinamik gösteriliyor, ayrı onaylanıyor, sipariş anında değişmez kopyası kaydediliyor ve müşteriye e-posta/PDF ile gönderiliyor.
- [ ] İade koşulları sayfası ve cayma istisnası ürün bazlı çalışıyor; RMA cayma süresini denetliyor.
- [ ] Ticari ileti izinleri kanal bazlı kaydediliyor, İYS'ye senkronlanıyor (veya seçilen yöntemle iletiliyor), ret anında gönderimi durduruyor.
- [ ] İndirimli ürünlerde son 30 günün en düşük fiyatı doğru hesaplanıp gösteriliyor; fiyat geçmişi eksiksiz.
- [ ] KVKK başvuruları kayıt altına alınıp süre takibi yapılıyor; saklama-imha kuralları kayıtlı ve loglu çalışıyor.
- [ ] `store:legal-check` eksik bilgi bırakmıyor; **hukukçu onayı alınmış** (yayın ön koşulu).
- [ ] `composer check` temiz; güvenlik incelemesi bulguları kapatılmış.

---

## 10. Açık sorular

1. Yasal metinleri hangi hukukçu/firma hazırlayacak; yer tutucu listesi onlarla birlikte mi kesinleşecek?
2. İYS entegrasyonu doğrudan İYS API ile mi, SMS/e-posta sağlayıcısının İYS hizmeti üzerinden mi?
3. Çerez bandı kendi bileşenimiz mi (öneri), yoksa bazı siteler için harici CMP driver'ı gerekli mi?
4. "Son 30 günün en düşük fiyatı" liste/kategori kartlarında da gösterilecek mi, yalnızca ürün sayfasında mı? Otomatik sepet kampanyaları geçmişe yazılacak mı? 🔎
5. Rıza ispatı için IP'nin hash'li saklanması yeterli mi, ham IP gerekli mi (ve ne kadar süre)? 🔎
6. Sipariş belgeleri PDF olarak mı saklanacak (depolama maliyeti), yoksa HTML + hash + istek üzerine PDF üretimi mi?
7. Tacir/kurumsal alıcılara ticari ileti kuralları ayrı uygulanacak mı? 🔎
8. Kişiye özel üretim (isim işleme vb.) tesbih ürünleri olacak mı? Cayma istisnası kapsamının netleştirilmesi 🔎.
9. Yurt dışı yerleşik servis sağlayıcıları (e-posta, analitik, CDN, hata izleme) listesi ve md. 9 aktarım mekanizması 🔎.
10. Periyodik imha aralığı ve her veri kategorisinin saklama süresi (hukukçu onaylı tablo) 🔎.
