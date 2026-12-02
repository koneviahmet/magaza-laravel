# Eklenti Sistemi

WordPress eklentileri gibi: kargo entegrasyonu, e-Arşiv bağlantısı, webhook, pazar yeri senkronu, özel blok gibi özellikleri **çekirdeğe dokunmadan** ekleyip panelden açıp kapatmak (Faz 22). Kararlar: K-088, K-092, K-093.

| | Tema ([THEMES.md](THEMES.md)) | Eklenti |
|---|---|---|
| İş mantığı | Yok (K-085) | Var — çekirdek Action'ları ve olayları üzerinden |
| PHP | Yalnızca `theme.php` → `ThemeContext` | Tam yetkili (K-092) |
| Veritabanı | Yok | Kendi migration'ları, tablolar `plg_{slug}_` önekli |
| Panel | Ayar alanları | Ayar şeması + kendi Filament kaynakları/sayfaları + izinler |
| Aynı anda | Bir tema | Birden çok eklenti, bağımlılıklarla |

> **Güvenlik:** eklenti kodu sunucuda tam yetkiyle çalışır. Yalnızca güvendiğiniz kaynaktan kurun. Panelden zip yükleme varsayılan kapalıdır (`PLUGINS_ALLOW_UPLOAD=false`); etkinleştirme, kaldırma ve yükleme yalnızca **Süper Admin**.

## Klasör yapısı

```
plugins/{slug}/                      # depo içi (dağıtımla gelir) — ya da storage/app/plugins/{slug} (panelden/CLI'dan kurulan)
  plugin.json                        # manifest
  src/Plugin.php                     # Plugins\{Studly}\Plugin extends App\Support\Plugins\AbstractPlugin
  src/...                            # diğer sınıflar (PSR-4: Plugins\{Studly}\ → src/)
  database/migrations/               # yalnızca plg_{slug}_ tabloları
  resources/views/                   # plugin-{slug}::ad
  blocks/{tip}/block.json + view.blade.php   # panelde "Bölgeler"e eklenebilen bloklar
  lang/tr.json                       # JSON çeviriler
  routes/web.php                     # (isteğe bağlı) web ara katmanıyla yüklenir
```

## plugin.json

```json
{
  "name": "Webhook bildirimleri",
  "slug": "webhook",                     // klasör adıyla aynı, ^[a-z][a-z0-9-]{1,31}$
  "version": "1.0.0",                    // semver
  "description": "…",
  "author": "…",
  "provider": "Plugins\\Webhook\\Plugin",  // (isteğe bağlı) varsayılan Plugins\{Studly}\Plugin
  "requires": {
    "core": "^1.0",                      // çekirdek sürümü (config store.core_version)
    "plugins": { "baska-eklenti": "^1.2" }
  },
  "permissions": { "view_deliveries": "Webhook gönderimlerini gör" },   // → plugin.webhook.view_deliveries
  "settings": {
    "url": { "type": "url", "label": "Hedef adres", "help": "…" },
    "secret": { "type": "secret", "label": "İmza anahtarı" },
    "order_placed": { "type": "toggle", "label": "Sipariş alındı", "default": true }
  }
}
```

Ayar alanı türleri: `text`, `textarea`, `url` (site içi `/…` ya da `https://`), `color`, `select` (`options`), `toggle`, `number` (`min`/`max`), `secret` (şifreli saklanır, panelde boş bırakılırsa eskisi korunur). Panel formu şemadan üretilir; değerler beyaz listeden geçer (blok alanlarıyla aynı temizleyici).

## Eklenti sınıfı

```php
<?php

declare(strict_types=1);

namespace Plugins\Webhook;

use App\Domain\Order\Events\OrderPlaced;
use App\Support\Plugins\AbstractPlugin;
use Filament\Panel;
use Illuminate\Support\Facades\Event;

final class Plugin extends AbstractPlugin
{
    protected function registerPlugin(): void
    {
        // container bağlamaları, $this->commands([...])
    }

    protected function bootPlugin(): void
    {
        Event::listen(OrderPlaced::class, fn (OrderPlaced $e) => SendWebhook::dispatch(/* … */)->afterCommit());
        $this->action('product.after_price', 'taksit');                 // resources/views/taksit.blade.php
        $this->action('body.close', fn () => $this->view('dugme', ['url' => $this->setting('url')]));
        $this->filter('body.classes', fn (array $c): array => [...$c, 'eklenti-x']);
        $this->shortcode('kargo', fn (array $attrs, string $inner) => $this->view('kargo', $attrs));
    }

    public function panel(Panel $panel): void
    {
        $panel->resources([Filament\DeliveryResource::class]);       // NavigationGroup::Plugins → "Eklentiler"
    }

    public function activate(): void {}    // migration + izinlerden sonra
    public function deactivate(): void {}  // veri silinmez
    public function uninstall(): void {}   // migration'lar geri alınmadan önce
}
```

- Ayar: `$this->setting('url')` · Blade'de `plugin_setting('webhook.url')` (secret alanları görünümde basmayın).
- Kancalar: [HOOKS.md](HOOKS.md). Eklentiye özel kanca adları `plugin.{slug}.…` önekiyle.
- Çekirdek olayları: `OrderPlaced`, `OrderStatusChanged`, `ReturnStatusChanged`, `PaymentSucceeded`, `PaymentNeedsReview`, `ProductPublished`, `ProductPriceChanged`, `StockLow`, `StockDepleted`, `ProductBackInStock`, `StockAdjusted`.

## Kurallar (otomatik denetlenir: `plugin:validate`, etkinleştirme, paket kurulumu)

1. Tablolar `plg_{slug}_` önekli (`webhook` → `plg_webhook_deliveries`). Migration'larda çekirdek tablolara `Schema::table/drop/rename` ve ham SQL (`DB::statement/unprepared/raw`) yok.
2. Çekirdek verisi Action ve olaylarla değişir; çekirdek tablolarına doğrudan yazılmaz (kod incelemesinde denetlenir).
3. `env()` yok — yapılandırma `plugin.json` "settings" ile.
4. Dış istekler yalnızca yöneticinin ayarladığı adreslere; SSRF koruması (örnek: `plugins/webhook/src/UrlGuard.php` — https, herkese açık IP, IP sabitleme, yönlendirme izlenmez).
5. Kişisel veri en aza: dış sisteme gönderilen gövdeye gereken alanlar dışında müşteri verisi konmaz (KVKK).
6. Kuyruk işleri ayar/gizli değeri yükte taşımaz; çalışırken `setting()` ile okur.

## Yaşam döngüsü

| İşlem | Ne olur |
|---|---|
| Etkinleştir | Uyumluluk (çekirdek, bağımlılıklar etkin ve sürümü uygun) → kural denetimi → `migrate --path=eklenti` → izinler → yükle → `activate()` |
| Devre dışı bırak | `deactivate()`; kanca/kısa kodlar kaldırılır; veri ve ayarlar korunur. Buna bağlı etkin eklenti varsa reddedilir |
| Kaldır | Devre dışı olmalı → `uninstall()` → `migrate:reset --path=eklenti` (**tablolar silinir**) → izinler ve ayarlar silinir → (isteğe bağlı) kurulu dosyalar silinir |
| Hata | Yüklenirken ya da `bootPlugin()`'de istisna → eklenti otomatik kapatılır, neden panelde görünür, yöneticilere bildirim gider |

Etkin eklentiler her istekte `booting` aşamasında yüklenir; panel kaynakları bir sonraki istekte görünür. Rota önbelleği kullanılıyorsa (`php artisan optimize`) rotası olan eklentiyi açıp kapattıktan sonra `php artisan route:cache` çalıştırın.

## Panel — Ayarlar → Eklentiler

`/yonetim/ayarlar/eklentiler`: liste (sürüm, kaynak, durum, uyumsuzluk/hata nedeni), etkinleştir, devre dışı bırak, ayarlar, kaldır; zip yükleme (`PLUGINS_ALLOW_UPLOAD=true` + Süper Admin). Ayarlar "ayarları yönet" yetkisiyle; yaşam döngüsü yalnızca Süper Admin. Eklenti izinleri Süper Admin'de her zaman vardır. Roller sabit olduğundan (Roller ve yetkiler ekranı salt okunur) başka bir role vermek gerekiyorsa eklentinin `activate()` yönteminde yapılır: `Role::findByName(Roles::Admin->value, 'web')->givePermissionTo($this->manifest()->permissionName('view_deliveries'))` — kaldırmada izin zaten silinir.

## Komutlar

| Komut | İş |
|---|---|
| `php artisan make:plugin {slug} [--name=] [--migration]` | İskelet: plugin.json, src/Plugin.php, görünüm, (örnek `plg_` migration) |
| `php artisan plugin:list` | Eklentiler, sürüm, kaynak, durum; geçersiz manifestler |
| `php artisan plugin:validate [slug]` | Manifest + kurallar + uyumluluk (CI'da kullanılabilir) |
| `php artisan plugin:enable {slug}` / `plugin:disable {slug}` | Etkinleştir / kapat (panel açılmıyorsa kurtarma) |
| `php artisan plugin:uninstall {slug} [--delete-files] [--force]` | Kaldır (veri silinir) |
| `php artisan plugin:install {zip} [--force]` | Paketten kur (`storage/app/plugins`) |

## Güvenli mod ve kurtarma

1. Eklenti siteyi açılmaz hâle getirdiyse: `.env` → `PLUGINS_SAFE_MODE=true` (hiçbir eklenti yüklenmez), `php artisan config:clear`.
2. `php artisan plugin:list` → sorunlu eklentiyi `php artisan plugin:disable {slug}`.
3. `PLUGINS_SAFE_MODE=false`. `php artisan store:doctor` "Eklentiler" bölümü güvenli modu, otomatik kapatılanları ve geçersiz manifestleri gösterir.

## Paket (zip)

- Tek kök klasör ya da kökte `plugin.json`; izinli uzantılar `php, json, css, js, woff(2), png, jpg, webp, md, txt`. Reddedilir: yol geçişi, mutlak yol, gizli dosya (`.htaccess` vb.), sembolik bağlantı, `phar`, `svg`, 20 MB üstü, depo içi eklentiyle aynı kod, kurallara uymayan migration.
- `php artisan theme:package`'ın karşılığı yok; dağıtmak için klasörü zip'leyin (`plugins/{slug}` → `{slug}/…`).
- Kurulan eklentinin CSS sınıfları tema derlemesine girmez (Tailwind yalnızca depo içi `plugins/`'i tarar): tema yardımcı sınıflarını kullanın ya da kendi CSS'inizi `head` kancasıyla ekleyin.

## Testler

Depo içi eklenti testleri `tests/Feature/Plugins/` altında (örnekler: `ExamplePluginsTest.php`). Test şeması depo içi eklentilerin migration'larını da kurar (`tests/TestCase.php`), böylece etkinleştirme testlerinde DDL çalışmaz. Eklenti sınıfları etkinleştirmeyle yüklenir; testte sınıfa etkinleştirmeden sonra başvurun.

## Örnek eklentiler

| Eklenti | Gösterdiği |
|---|---|
| `plugins/whatsapp-destek` | Ayar şeması, kancalar (`body.close`, `product.after_add_to_cart`), eklenti görünümleri, eklenti bloğu (`whatsapp-iletisim`) |
| `plugins/webhook` | Çekirdek olayları, kendi tablosu ve modeli, kuyruk işi (imzalı, tekrar denemeli), `secret` ayar, SSRF koruması, panel kaynağı (`NavigationGroup::Plugins`), izin |
