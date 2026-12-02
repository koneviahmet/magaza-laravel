# Faz 22 — Eklenti (plugin) sistemi: uygulama planı

> Üst plan: [../PLAN.md](../PLAN.md) → Faz 22 · Durum: ✅ Tamamlandı (2026-12-01) · Ön koşul: Faz 21 kanca sistemi · Karar: K-088
> Uygulanan tasarım ve kullanım: [../PLUGINS.md](../PLUGINS.md) · Kararlar K-092 (güvenilir kod, yükleme = dağıtım), K-093 (durum ayarlarda, `booting` yükleme, otomatik kapatma).

## 1. Amaç

WordPress eklentileri gibi: kargo firması entegrasyonu, e-Arşiv bağlantısı, pazar yeri senkronu, özel kampanya kuralı gibi özellikleri **çekirdeğe dokunmadan** ekleyip panelden açıp kapatmak.

## 2. Temadan farkı

| | Tema | Eklenti |
|---|---|---|
| İş mantığı | **Yok** (K-085) | Var — ama çekirdek Action'ları ve olayları üzerinden |
| Veritabanı | Yok | Kendi migration'ları (tablo öneki `plg_{slug}_`) |
| Panel | Ayar alanları | Kendi Filament sayfaları/kaynakları, izinleri |
| Etkin sayısı | Bir tema | Birden çok eklenti |

## 3. Tasarım özeti

- `plugins/{slug}/plugin.json` (ad, sürüm, `requires.core`, `requires.plugins`, izinler, ayar şeması) + `src/Plugin.php` (`AbstractPlugin` → Laravel ServiceProvider): `register()`, `boot()`, `activate()`, `deactivate()`, `uninstall()` (veri silme onaylı).
- Konumlar: depo içi `plugins/` ve yüklenenler için `storage/app/plugins/` (Faz 21 tema paketleriyle aynı güvenlik hattı: `PLUGINS_ALLOW_UPLOAD` varsayılan kapalı, yalnızca Süper Admin, paket doğrulama). Composer otomatik yükleme eklenti başına PSR-4 kaydı.
- Genişleme noktaları: Faz 21 kancaları + çekirdek olaylar (`OrderPlaced`, `OrderStatusChanged`, `PaymentSucceeded`…) + sürücü kayıtları (ödeme `PaymentManager`, kargo hesaplayıcı, SMS sağlayıcı, kampanya kuralı) + panel kaydı.
- Panel **Eklentiler** ekranı: liste, etkinleştir/devre dışı bırak, ayarlar, kaldır; bağımlılık ve sürüm uyumu denetimi; hata veren eklenti otomatik devre dışı + yönetici uyarısı (güvenli mod).
- Mimari kurallar: eklenti çekirdek modellerin tablolarına doğrudan yazmaz (Action kullanır); `env()` yok; testleri `plugins/{slug}/tests`.
- Örnek eklentiler: **WhatsApp destek** (ayar + kanca + eklenti bloğu) ve **Webhook bildirimleri** (olaylar + kendi tablosu + kuyruk işi + panel kaynağı + izin + SSRF koruması). Taslaktaki "kargo takip" çekirdekte zaten vardı (gönderi takip bağlantısı), "Instagram akışı" dış API anahtarı gerektirdiği için örnek olarak seçilmedi.

## 4. Adımlar (ana hatlar)

22.1 Manifest + keşif + etkin eklenti kaydı · 22.2 Yaşam döngüsü (etkinleştir/migration/kaldır) · 22.3 Sürücü ve panel genişleme noktaları · 22.4 Panel ekranı + güvenli mod · 22.5 Paket yükleme (bayrak arkasında) · 22.6 `make:plugin`, `plugin:list` · 22.7 Örnek eklentiler, dokümanlar (PLUGINS.md), güvenlik incelemesi.

## 5. Uygulamada taslaktan farklar (2026-12-01)

| Taslak | Uygulanan | Neden |
|---|---|---|
| Composer'a eklenti başına PSR-4 kaydı | Çalışma zamanı otomatik yükleyicisi (`PluginManager`, yalnızca `Plugins\{Studly}\` → `src/`) | Panelden kurulan eklenti için `composer dump-autoload` gerekmez; çekirdek sınıflar gölgelenemez |
| Eklenti testleri `plugins/{slug}/tests` | `tests/Feature/Plugins/` | Pest/RefreshDatabase yapılandırması tek yerde; test şeması depo içi eklenti tablolarını da kurar |
| Sürücü kayıtları (ödeme, kargo, SMS, kampanya kuralı) | **Kısmen** — ödeme sürücüsü `PaymentManager::extend()` ile kaydedilebilir, ancak paneldeki kart sağlayıcısı listesi sabit (`ManagePaymentSettings`); kargo/SMS/kampanya kuralı için kayıt API'si yok. Eklentiler bugün kancalar, olaylar, bloklar, kısa kodlar, panel kaynakları ve container bağlamalarıyla genişletir | Her alan için kayıt API'si + panel listesi ayrı tasarım ister; ilk gerçek ihtiyaçta (ör. yeni kargo firması eklentisi) eklenecek |
| Kaldırırken onay | Panelde onay penceresi, CLI'da `--force` olmadan soru | — |
