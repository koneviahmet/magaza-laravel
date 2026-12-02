# Faz 18 — İlk site: tesbih mağazası yayına alma: uygulama planı

> Üst plan: [../PLAN.md](../PLAN.md) → Faz 18 · Yayın öncesi kontrol: [../SECURITY.md](../SECURITY.md) → "Yayın öncesi kontrol listesi"
> Durum: ⚪ Bekliyor · Ön koşul: Faz 0–17 tamam (özellikle 13 yasal uyum, 14 güvenlik, 16 CI yeşil, 17 dağıtım hattı). Faz 1'den ertelenen **hata izleme** bu fazda kurulur.

---

## 1. Amaç ve kapsam

tesbih mağazasını gerçek ürünler, gerçek ödeme ve gerçek alan adıyla **güvenli, ölçülebilir ve geri alınabilir** şekilde yayına almak. Yayın günü sürpriz olmaması için her şey önce staging'de prova edilir; canlıya geçiş bir **runbook** ile yapılır.

**Kapsam içi:** marka/tema ayarları, katalog yapısı ve içerik girişi, yasal metinler, alan adı/DNS/SSL/Cloudflare, e-posta teslim edilebilirliği (SPF/DKIM/DMARC), hata izleme ve uptime izleme, yedek geri yükleme testi, ödeme canlı mod geçişi, Search Console/Analytics, yayın günü runbook'u ve yayın sonrası gözlem.

**Sorumluluk ayrımı**

| İş | Kim |
|---|---|
| Kod, yapılandırma, kontrol listeleri, staging provaları | Geliştirici (Claude yardımıyla) |
| Alan adı satın alma, DNS paneline erişim, Cloudflare/sunucu hesabı | **Kullanıcı** |
| Ödeme sağlayıcı sözleşmesi, canlı API anahtarları ve bunların panele girilmesi | **Kullanıcı** (anahtarlar hiçbir zaman sohbete, depoya, `.env.example`'a veya loga yazılmaz) |
| Yasal metinlerin içeriği ve firma bilgileri, ETBİS/VERBİS/İYS kayıtları | **Kullanıcı** (gerekirse avukat/mali müşavir) |
| Ürün fotoğrafları ve açıklamaları | Kullanıcı (toplu içe aktarma şablonu geliştiriciden) |
| Hata izleme / uptime / e-posta servisi hesapları | Kullanıcı açar, geliştirici bağlar |

---

## 2. Araçlar ve servisler

### 2.1 Hata izleme: Sentry ve Laravel Nightwatch karşılaştırması

| Ölçüt | **Sentry** (`sentry/sentry-laravel`) | **Laravel Nightwatch** (`laravel/nightwatch`) |
|---|---|---|
| Odak | Genel hata izleme + performans (tracing) + oturum tekrarı | Laravel'e özel gözlemlenebilirlik: istek, sorgu, job, komut, zamanlanmış görev, mail, cache, dış HTTP, istisna |
| Ön yüz (JS) hataları | **Var** (`@sentry/browser`), kaynak haritası, Web Vitals | Yok (sunucu tarafı) |
| Laravel derinliği | İyi (breadcrumb, sorgu, kuyruk) | **Çok derin** (job yaşam döngüsü, zamanlayıcı kaçırmaları, yavaş sorgu, kullanıcı bazlı etki) |
| Kurulum | Paket + DSN | Paket + **sürekli çalışan ajan süreci** (`php artisan nightwatch:agent`, supervisor/Forge daemon) |
| Sürüm (release) takibi | Var (etiket → hata ilişkisi, regresyon) | Dağıtım işaretleri |
| CSP raporu alma | **Var** (Faz 14 rapor hedefi olabilir) | Yok |
| Kişisel veri | `send_default_pii=false`, `before_send` ile maskeleme | Yapılandırılabilir örnekleme/redaksiyon |
| Veri konumu | ABD veya AB (EU bölgesi seçilebilir); self-host seçeneği | Laravel bulutu (bölge seçeneği sınırlı — kurulumda doğrulanacak) |
| Ücretsiz katman | Var (aylık olay kotalı) | Var (olay kotalı) |
| Çoklu site | Proje başına site; tek organizasyon | Uygulama/ortam başına; tek hesap |

**Öneri:** Başlangıçta **Sentry (EU bölgesi)** — hem PHP hem tarayıcı hatalarını, CSP raporlarını ve sürüm regresyonlarını tek yerde toplar; ajan süreci gerektirmez. Kuyruk/zamanlayıcı görünürlüğü ihtiyacı artarsa (çoklu site, yoğun job) **Nightwatch** ek olarak veya yerine değerlendirilir. Karar **K-0xx** olarak yazılır (kullanıcı onayı gerekir, §10).

Sentry yapılandırma özeti:

```php
// config/sentry.php (yayımlandıktan sonra)
'dsn' => env('SENTRY_LARAVEL_DSN'),
'release' => config('store.core_version'),
'environment' => env('APP_ENV'),
'send_default_pii' => false,
'traces_sample_rate' => (float) env('SENTRY_TRACES_SAMPLE_RATE', 0.05),
'before_send' => [App\Support\Monitoring\ScrubSentryEvent::class, '__invoke'], // Faz 14 maskeleme kuralları
```

Kritik hata bildirimi (Faz 1'den bekleyen): Sentry uyarı kuralı → e-posta (+ isteğe bağlı Telegram/Slack): yeni istisna türü, ödeme callback hatası, `PaymentAmountMismatch`, 5 dk'da > 20 hata.

### 2.2 Diğer servisler

| Servis | Seçenekler | Öneri / gerekçe |
|---|---|---|
| DNS + CDN + WAF | **Cloudflare** (Free/Pro) | Turnstile ve R2 ile aynı yerde; Full (strict) SSL; WAF yönetilen kurallar (Pro). |
| Origin SSL | Let's Encrypt (Forge/Ploi otomatik) veya Cloudflare Origin CA | Let's Encrypt: Cloudflare kapatılsa da geçerli sertifika kalır → öneri. |
| İşlem e-postası (transactional) | Postmark, Amazon SES, Mailgun, Resend | **Postmark** (teslim edilebilirlik, kolay DKIM) veya maliyet öncelikliyse **SES (eu-central-1)**. Pazarlama e-postası ayrı akış/alt alan adı (`news.tesbih.com`). |
| Kurumsal posta kutusu | Google Workspace, Zoho, Yandex 360, hosting | Kullanıcı tercihi; SPF kaydına dahil edilir. |
| Uptime / SSL süresi / cron izleme | Oh Dear, Better Stack, UptimeRobot | **Oh Dear** (Laravel uyumlu zamanlanmış görev izleme, SSL/DNS/bozuk bağlantı) veya ücretsiz başlangıç için UptimeRobot. |
| Analitik | GA4 (+ GTM), Search Console, Bing Webmaster | Çerez onayına bağlı (Faz 13); Consent Mode v2. |
| E-posta testi | mail-tester.com, Google Postmaster Tools, MXToolbox | Yayın öncesi ≥ 9/10. |

---

## 3. Yapılandırma örnekleri

### 3.1 DNS kayıtları (Cloudflare; örnek alan adı `tesbih.com` — gerçek alan adı kullanıcıdan)

| Tür | Ad | Değer | Proxy | Not |
|---|---|---|---|---|
| A | `@` | `<sunucu IPv4>` | Açık | |
| AAAA | `@` | `<sunucu IPv6>` | Açık | Sunucuda IPv6 varsa |
| CNAME | `www` | `tesbih.com` | Açık | Uygulama/Cloudflare kuralı ile `www` → kök 301 |
| CNAME | `cdn` | R2 özel alan adı | Açık | Faz 15 medya |
| A | `staging` | `<staging IP>` | Açık | Cloudflare Access ile korumalı |
| MX | `@` | Posta sağlayıcının MX kayıtları | — | |
| TXT | `@` | `v=spf1 include:<posta kutusu sağlayıcı> include:<transactional sağlayıcı> -all` | — | **Tek** SPF kaydı; 10 DNS sorgu sınırı |
| CNAME/TXT | `<selector>._domainkey` | Sağlayıcının DKIM kaydı (her sağlayıcı için ayrı) | — | |
| TXT | `_dmarc` | `v=DMARC1; p=none; rua=mailto:dmarc@tesbih.com; fo=1; adkim=s; aspf=s` | — | Aşamalı sıkılaştırma ↓ |
| CNAME | `pm-bounces` (Postmark) / sağlayıcıya göre | Return-Path | — | SPF hizalaması için |
| CAA | `@` | `0 issue "letsencrypt.org"` + Cloudflare'in kullandığı CA'lar | — | Cloudflare Universal SSL CA'larını kırmamak için listesi kurulumda doğrulanır |

**DMARC aşamaları:** `p=none` (2 hafta rapor topla) → `p=quarantine; pct=25` → `p=quarantine; pct=100` → `p=reject`. Raporlar için ücretsiz bir DMARC rapor çözümleyici (ör. Postmark DMARC, dmarcian ücretsiz katman).

### 3.2 Cloudflare ayarları

| Ayar | Değer |
|---|---|
| SSL/TLS | **Full (strict)**, minimum TLS 1.2, TLS 1.3 açık |
| Always Use HTTPS / Automatic HTTPS Rewrites | Açık |
| HSTS | Uygulama gönderiyor (Faz 14); Cloudflare'de ikinci kez açma |
| Brotli, HTTP/3 | Açık |
| WAF | Yönetilen kurallar (Pro) veya ücretsiz özel kurallar: admin yoluna yurt dışı + bilinen bot → challenge; `/odeme/bildirim/*` → **tüm bot/challenge kurallarından muaf** (iyzico/PayTR sunucuları POST eder) |
| Rate limiting kuralı | `/giris`, `/{admin_path}/login`: 10/dk/IP → block (uygulama limitine ek katman) |
| Bot Fight Mode | **Kapalı** (ödeme callback'lerini ve 3D dönüşlerini kırabilir); yerine özel kurallar |
| Cache Rules | Faz 15 kararına göre (oturum çerezi varsa bypass) |
| Origin koruma | Sunucu güvenlik duvarında 80/443 yalnızca Cloudflare IP aralıklarına açık (SSH ayrı, anahtar ile) |

### 3.3 Canlı `.env` farkları (Faz 17 şablonuna ek)

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://tesbih.com
LOG_LEVEL=warning
CSP_REPORT_ONLY=false          # staging'de 2 hafta report-only sonrası
SECURITY_HSTS=true
TURNSTILE_ENABLED=true
SENTRY_LARAVEL_DSN=            # kullanıcı tarafından girilir
SENTRY_TRACES_SAMPLE_RATE=0.05
```

Ödeme anahtarları `.env`'de **değil**, panelde (Ayarlar → Ödeme) şifreli ayar olarak; "Canlı mod" anahtarı ayrı ve onay penceresi ister.

---

## 4. Uygulama adımları

### 18.1 Marka ve tema (T-30 gün)
- [ ] Marka kimliği girdileri kullanıcıdan: logo (SVG kaynak → PNG/WebP türevleri; SVG yükleme kapalı olduğundan logo tema varlığı olarak eklenir), favicon seti, renk paleti, yazı tipleri (lisans kontrolü)
- [ ] Tema seçimi ("Zarif" öneri) ve tema ayarları; ana sayfa bölümleri
- [ ] Kontrast/erişilebilirlik kontrolü (WCAG 2.2 AA) marka renkleriyle
- [ ] `sites/tesbih/` override'ları (gerekirse çeviri ezmeleri: `lang/tr.json`)

### 18.2 Katalog yapısı ve içerik (T-30 → T-7)
- [ ] Kategori ağacı onayı: Kehribar (sıkma, damla, ateş), Oltu taşı, Kuka, Gümüş, Sedef, Yüsr, Tesbih aksesuarları (imame, püskül) — son liste kullanıcıdan
- [ ] Ürün özellikleri (attribute): malzeme, boncuk sayısı (33/45/99…), boncuk ölçüsü (mm), boncuk şekli, püskül tipi, imame tipi, ağırlık (g), sertifika (kehribar için), renk
- [ ] Varyant kuralları (ör. boncuk ölçüsü × püskül rengi) ve SKU formatı (`TSB-KHR-0001-08MM`)
- [ ] Toplu içe aktarma şablonu (CSV/Excel) ve örnek dolu satırlar → kullanıcı doldurur
- [ ] Fotoğraf standardı: beyaz/nötr zemin, ≥ 2000 px, ürün başına 4–8 görsel, dosya adı = SKU; içe aktarmada eşleşme
- [ ] Kargo yöntemleri ve desi/ağırlık tabloları; ücretsiz kargo eşiği
- [ ] KDV sınıfları (ürün türüne göre oran — mali müşavir teyidi)
- [ ] Statik sayfalar: Hakkımızda, İletişim, SSS, Kargo ve teslimat, İade koşulları
- [ ] SEO: kategori/ürün meta şablonları, `robots.txt`, `sitemap.xml`, 301 yönlendirmeleri (eski site varsa URL eşleme tablosu)

### 18.3 Yasal uyum (T-21 gün)
- [ ] Firma bilgileri (unvan, MERSİS, vergi dairesi/no, adres, KEP, telefon) ayarlara
- [ ] KVKK aydınlatma metni, açık rıza metinleri, çerez politikası — kullanıcı/avukat onayı
- [ ] Mesafeli satış sözleşmesi ve ön bilgilendirme formu şablonları (dinamik alanlar test siparişiyle doğrulanır)
- [ ] İptal/iade koşulları
- [ ] **ETBİS** kaydı (e-ticaret sitesi bildirimi) — kullanıcı; kayıt numarası/QR altbilgiye
- [ ] **VERBİS** kayıt yükümlülüğü değerlendirmesi — kullanıcı/avukat
- [ ] **İYS** kaydı (pazarlama e-posta/SMS izinleri) — kullanıcı
- [ ] E-arşiv/e-fatura süreci (entegratör veya manuel) — kullanıcı/mali müşavir
- [ ] Son 30 gün en düşük fiyat gösterimi (Faz 13) indirimli ürünlerde kontrol

### 18.4 Altyapı ve alan adı (T-14 gün)
- [ ] Canlı sunucu (Faz 17 şablonu) + staging sunucusu; Forge/Ploi site izolasyonu
- [ ] Alan adı Cloudflare'e taşındı/eklendi (kullanıcı); DNS kayıtları §3.1 (önce staging alt alan adı)
- [ ] Origin SSL (Let's Encrypt) + Cloudflare Full (strict); `www` → kök yönlendirmesi
- [ ] Sunucu güvenlik duvarı: 80/443 yalnızca Cloudflare IP'leri; SSH anahtar ile, parola kapalı, `fail2ban`
- [ ] Cloudflare WAF/rate limit/cache kuralları (§3.2); ödeme callback muafiyeti
- [ ] `store:install --no-interaction` ile canlı kurulum (demo veri **yok**); Süper Admin ilk girişte 2FA
- [ ] Ek admin kullanıcıları (Yönetici/Editör/Destek) — hepsinde 2FA
- [ ] Zamanlayıcı cron, Horizon daemon, `store:doctor` yeşil

### 18.5 E-posta (T-14 gün)
- [ ] Transactional sağlayıcı hesabı (kullanıcı) ve alan adı doğrulaması
- [ ] SPF (tek kayıt, `-all`), DKIM (her sağlayıcı), DMARC `p=none` + rapor adresi, Return-Path CNAME
- [ ] `MAIL_*` yapılandırması; gönderen adresleri: `siparis@`, `destek@`, `no-reply@` (yanıtlar destek kutusuna)
- [ ] Tüm şablonların test gönderimi (sipariş alındı, ödeme alındı, kargoya verildi, iptal, şifre sıfırlama, e-posta doğrulama)
- [ ] mail-tester.com ≥ 9/10; Gmail ve Outlook'ta gelen kutusuna düşüyor
- [ ] Google Postmaster Tools kaydı
- [ ] DMARC sıkılaştırma takvimi (T+14: quarantine 25 %, T+28: quarantine 100 %, T+42: reject)

### 18.6 İzleme ve hata takibi (T-14 gün)
- [ ] Hata izleme kararı (§2.1, kullanıcı onayı) ve kurulumu; PII maskeleme; sürüm etiketi
- [ ] Ön yüz hata izleme (Sentry seçilirse) — çerez kullanmayan yapılandırma, kaynak haritaları CI'da yüklenir, CSP'ye host eklenir
- [ ] Uyarı kuralları (yeni istisna, ödeme hatası, hata patlaması) → e-posta
- [ ] Uptime: ana sayfa, `/up`, ürün sayfası, checkout ilk adımı; SSL bitiş; DNS değişimi; zamanlanmış görev heartbeat (Horizon, backup, schedule)
- [ ] Horizon bildirimleri (`Horizon::routeMailNotificationsTo`) — uzun bekleyen kuyruk
- [ ] `backup:monitor` bildirimleri

### 18.7 Yedek ve geri yükleme testi (T-10 gün) — zorunlu
- [ ] Canlı sunucudan ilk tam yedek (`backup:run`) uzak diske düştü, şifreli
- [ ] **Geri yükleme provası:** boş bir staging veritabanına + boş `storage/` dizinine geri yükle
  - [ ] Zip'i indir, parolayla aç (parola yalnızca parola yöneticisinden)
  - [ ] SQL dökümünü içe aktar; tablo satır sayılarını kaynakla karşılaştır (betik)
  - [ ] Medya dosyalarını geri koy, `media-library:regenerate --only-missing` gerekirse
  - [ ] Uygulamayı geri yüklenen veriyle aç: giriş, ürün listesi, sipariş detay, fatura PDF
  - [ ] Süreyi ölç → **RTO** kaydı; yedek zamanından → **RPO** kaydı
- [ ] `docs/RUNBOOK-RESTORE.md` yaz (adım adım, ekran görüntüsüz, komutlarla)
- [ ] Yedek parolası ve depo erişiminin **ikinci bir kişide** de bulunması (anahtar kişi riski)

### 18.8 Ödeme canlı mod (T-7 → T-1)
- [ ] Sağlayıcı (iyzico/PayTR) canlı üye işyeri onayı — kullanıcı
- [ ] Sağlayıcı panelinde callback/bildirim URL'si: `https://tesbih.com/odeme/bildirim/{driver}` — kullanıcı (geliştirici URL'yi verir)
- [ ] **Canlı API anahtarlarını kullanıcı kendisi panele girer** (Ayarlar → Ödeme). Anahtarlar sohbete, e-postaya, depoya, `.env.example`'a, ekran görüntüsüne yazılmaz; girildikten sonra panelde yalnızca maskeli görünür
- [ ] Test anahtarlarının kaldırıldığı / test modunun kapalı olduğu panelden ve `store:doctor`'dan doğrulanır
- [ ] Taksit seçenekleri ve komisyon yansıtma ayarları (kullanıcı kararı)
- [ ] **Gerçek düşük tutarlı test alışverişi** (kullanıcının kendi kartıyla, kullanıcı tarafından): 3D Secure → callback → sipariş "ödendi" → e-posta → sağlayıcı panelinde işlem görünür
- [ ] Aynı siparişin **iadesi** (tam iade) → sipariş durumu + muhasebe kaydı + e-posta
- [ ] Havale/EFT ve kapıda ödeme (açıksa) uçtan uca
- [ ] Ödeme callback'leri Cloudflare'den geçiyor mu (WAF muafiyeti) — sağlayıcı panelinde bildirim başarılı

### 18.9 Son kontroller (T-3 → T-1)
- [ ] SECURITY.md "Yayın öncesi kontrol listesi"nin tamamı (aşağıda §5)
- [ ] Faz 15 performans hedefleri canlı sunucuda (Lighthouse mobil ≥ 90, k6 smoke)
- [ ] Tarayıcı/cihaz kontrolü: iOS Safari, Android Chrome, masaüstü Chrome/Firefox/Safari/Edge
- [ ] 404/500 sayfaları markalı ve bilgi sızdırmıyor; bakım modu sayfası hazır
- [ ] `robots.txt` canlıda indekslemeye açık, staging'de kapalı (`Disallow: /` + `X-Robots-Tag: noindex` + Cloudflare Access)
- [ ] Yayın günü runbook'u (§6) gözden geçirildi; geri dönüş kararı için kim yetkili belirlendi

### 18.10 Yayın günü ve sonrası
- [ ] Runbook (§6) uygulanır
- [ ] Google Search Console (alan adı mülkü, DNS TXT doğrulaması) + sitemap gönderimi
- [ ] GA4 + GTM (Consent Mode v2, yalnızca onayla); Merchant Center beslemesi (Faz 11)
- [ ] Bing Webmaster Tools (isteğe bağlı)
- [ ] T+1, T+7, T+30 gözden geçirmeleri (§7)
- [ ] HSTS preload başvurusu (T+30, sorun yoksa)
- [ ] PLAN.md (Faz 18 ✅), CHANGELOG.md, DECISIONS.md (hata izleme, e-posta sağlayıcı), SECURITY.md güncelle

---

## 5. Yayın öncesi kontrol listesi (birleşik — SECURITY.md'yi genişletir)

**Uygulama**
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`
- [ ] `php artisan about` çıktısı: önbellekler (config/route/view/event) açık, sürücüler doğru
- [ ] `store:doctor` tamamen yeşil
- [ ] Bekleyen migration yok; `DB::prohibitDestructiveCommands` aktif
- [ ] Demo veri yok; test kullanıcıları/siparişleri temizlendi (test alışverişi siparişi "test" notuyla arşivli)

**Güvenlik**
- [ ] HTTPS zorunlu, HSTS açık, securityheaders.com **A+**
- [ ] CSP enforce modunda, son 7 günde ihlal raporu yok (staging)
- [ ] Tüm admin hesaplarında 2FA aktif; admin yolu varsayılan değil
- [ ] Rate limit ve Turnstile canlı anahtarlarla çalışıyor
- [ ] `composer audit` / `npm audit` temiz; son `/security-review` bulguları kapalı
- [ ] `storage/`, `.env`, `.git`, `vendor/`, `docs/` web'den erişilemiyor (`curl` ile 404/403 kontrolü)
- [ ] Hata sayfaları yığın izi/sürüm bilgisi sızdırmıyor; `X-Powered-By` yok
- [ ] Sunucu: yalnızca 22 (anahtar) / 80 / 443; otomatik güvenlik güncellemeleri açık

**Ödeme**
- [ ] Canlı mod açık, test anahtarları kaldırıldı (kullanıcı girdi, maskeli görünüyor)
- [ ] Gerçek test alışverişi + iade başarılı
- [ ] Callback URL'leri sağlayıcı panelinde doğru; WAF muafiyeti çalışıyor

**Veri ve süreklilik**
- [ ] Yedekleme çalışıyor, şifreli, uzak diskte; **geri yükleme provası yapıldı** (RTO/RPO kayıtlı)
- [ ] Hata izleme ve uptime uyarıları test bildirimiyle doğrulandı

**E-posta ve DNS**
- [ ] SPF/DKIM/DMARC geçerli (MXToolbox), mail-tester ≥ 9/10
- [ ] `www` → kök yönlendirme, CAA kaydı, IPv6 (varsa)

**Yasal ve içerik**
- [ ] KVKK, çerez, mesafeli satış, ön bilgilendirme, iade metinleri yayında ve onaylı
- [ ] Çerez bandı: reddedilince analitik/pazarlama script'i yüklenmiyor
- [ ] ETBİS bilgisi altbilgide; firma bilgileri iletişim sayfasında
- [ ] Ürün fiyatları, stokları, görselleri, kargo ücretleri kontrol edildi (rastgele 20 ürün örneklemi)

---

## 6. Yayın günü runbook'u (özet)

| Zaman | Adım | Geri dönüş tetikleyicisi |
|---|---|---|
| T-0 09:00 | Son yedek (`backup:run`), etiket `v1.0.0` canlıda olduğunu doğrula | — |
| 09:15 | Bakım modu kapalı; Cloudflare Access/şifre koruması kaldırılır (yayın anı) | — |
| 09:20 | DNS (staging'den canlıya) zaten T-2'de geçirildiyse yalnızca erişim koruması kalkar | — |
| 09:30 | Smoke: ana sayfa, kategori, ürün, sepet, checkout (havale ile gerçek sipariş), giriş/kayıt, şifre sıfırlama e-postası | Kritik akış çalışmıyor |
| 10:00 | Kart ile gerçek küçük alışveriş + iade (kullanıcı) | Ödeme başarısız / callback gelmiyor |
| 10:30 | Search Console, sitemap, analitik doğrulama | — |
| Gün boyu | Sentry/uptime/Horizon ekranları açık; saatlik kontrol | 5 dk'da > 20 hata, ödeme başarı oranı < %90 |

**Geri dönüş:** (1) kod sorunu → Forge/Ploi önceki sürüm (yayın öncesi sürüm yoksa bakım modu + düzeltme); (2) ödeme sorunu → ödeme yöntemini panelden geçici kapat, havale/EFT açık kalsın; (3) veri sorunu → `RUNBOOK-RESTORE.md`. Karar yetkilisi: kullanıcı.

---

## 7. Yayın sonrası gözlem

| Zaman | Kontrol |
|---|---|
| T+1 | Hata listesi sıfırlandı; ilk gerçek siparişler uçtan uca; e-posta teslim oranları; yedek gece çalıştı |
| T+7 | Core Web Vitals (Search Console + RUM), sorgu/yanıt süreleri, kuyruk birikimi, DMARC raporları, Search Console kapsam hataları |
| T+14 | DMARC `quarantine 25%` |
| T+30 | İkinci geri yükleme provası (aylık rutin başlangıcı), HSTS preload, güvenlik incelemesi tekrarı, maliyet gözden geçirme |

---

## 8. Test planı

| Tür | Test |
|---|---|
| Otomatik (CI) | Tüm Faz 16 paketi `v1.0.0` etiketinde yeşil |
| Staging prova | Runbook'un tamamı staging'de bir kez kuru çalıştırma (T-5) |
| Smoke betiği | `deploy/wait-and-verify.sh` + genişletilmiş kritik sayfa listesi (canlı) |
| Manuel uçtan uca | Misafir + üye satın alma (her ödeme yöntemi), iade, iptal, kargo bildirimi, şifre sıfırlama, KVKK veri indirme talebi |
| E-posta | Her şablon × Gmail/Outlook/Apple Mail görünüm ve teslim kontrolü |
| Güvenlik | securityheaders.com, Observatory, SSL Labs (A+), `curl` ile hassas yol kontrolleri |
| Yedek | Geri yükleme provası (satır sayısı karşılaştırma betiği) |
| Performans | Lighthouse (4 sayfa, mobil), k6 smoke (10 kullanıcı, 2 dk) canlıda yoğun olmayan saatte |
| Cihaz | iOS Safari, Android Chrome, masaüstü 4 tarayıcı |

---

## 9. Kabul kriterleri

1. `https://tesbih.com` (gerçek alan adı) yayında; SSL Labs **A+**, securityheaders.com **A+**.
2. Gerçek kartla yapılan test alışverişi ödenmiş siparişe dönüştü, e-postası geldi ve iadesi başarıyla tamamlandı; canlı anahtarlar yalnızca kullanıcı tarafından panele girildi.
3. SPF, DKIM, DMARC geçerli; mail-tester ≥ 9/10; sipariş e-postaları gelen kutusuna düşüyor.
4. Yedekten geri yükleme provası yapıldı, RTO/RPO kayıtlı, `RUNBOOK-RESTORE.md` mevcut.
5. Hata izleme ve uptime uyarıları canlıda ve test bildirimiyle doğrulandı.
6. §5 yayın öncesi kontrol listesinin tamamı işaretli.
7. Lighthouse mobil ≥ 90 (4 kritik sayfa) canlıda.
8. Search Console doğrulandı, sitemap gönderildi; analitik yalnızca onayla çalışıyor.
9. İlk 7 günde çözülmemiş kritik hata (ödeme/sipariş/veri) yok.

---

## 10. Açık sorular

1. **Alan adı:** kesin alan adı nedir (`.com`, `.com.tr`)? Kayıt kimde, DNS paneline erişim var mı?
2. **Hata izleme:** Sentry (EU) önerisi onaylanıyor mu, yoksa Nightwatch mı? Bütçe sınırı?
3. **Transactional e-posta sağlayıcısı:** Postmark mı, Amazon SES mi? Kurumsal posta kutuları hangi sağlayıcıda?
4. **Ödeme sağlayıcı(lar):** ilk gün yalnızca iyzico mu, PayTR de mi? Taksit ve komisyon politikası?
5. **Yedek RPO/RTO hedefi:** kabul edilebilir en fazla veri kaybı (ör. 6 saat) ve geri dönüş süresi (ör. 2 saat)?
6. **Eski site var mı?** Varsa URL eşleme (301) ve müşteri/sipariş verisi taşınacak mı (KVKK açısından açık rıza durumu)?
7. **Yayın tarihi ve yoğun dönem:** kampanya/bayram dönemine denk geliyor mu (Ramazan/Kandil öncesi tesbih talebi artışı → yük testi ve stok hazırlığı)?
8. **Yasal yükümlülükler:** ETBİS, VERBİS, İYS kayıtları ve e-arşiv entegratörü için sorumlu kişi/mali müşavir kim?
9. **Kurumsal kimlik:** logo/renk/yazı tipi hazır mı, tasarım desteği gerekiyor mu?
