# Kurulum ve dağıtım

Tek kod tabanı, **site başına ayrı kurulum ve veritabanı** (K-004). Ayrıntılı plan: [plans/faz-17-coklu-site-dagitim.md](plans/faz-17-coklu-site-dagitim.md)

## Yeni site kurmak

> Üç kurulum yolu (web sihirbazı `/kurulum`, `install.json`, kurulum API'si) ve boş sunucu hazırlama betiği: [INSTALL.md](INSTALL.md).

1. Sunucuda site açın (Forge/Ploi: yeni site + veritabanı + Let's Encrypt; elle: `deploy/` şablonları). Her site **ayrı veritabanı, ayrı Linux kullanıcısı** ve kendi `.env`'i ile çalışır.
2. `.env`: `.env.example`'dan kopyalayın; **DB_*** ve **REDIS_*** değerlerini girin (Forge/Ploi doldurur). Aynı Redis'i paylaşan siteler `STORE_CODE` ile ayrışır (önbellek, oturum çerezi, Redis ve Horizon önekleri bu koddan türetilir).
3. İlk dağıtım (aşağıdaki betik veya panel), ardından:

```bash
php artisan store:install
```

Sihirbaz sorar: site kodu, mağaza adı, adres, tema, para birimi, diller, sipariş öneki, panel yolu (rastgele önerilir), yönetici ve demo veri. Sonra `.env`'deki siteye özel değerleri yazar, `APP_KEY` üretir (boşsa), tabloları kurar, roller/iller/kargo/yasal metin iskeletlerini yükler, ayarları kaydeder, `sites/{kod}/` iskeletini açar, `storage:link` yapar ve sürümü kaydeder. Adımlar tekrar çalıştırılabilir; başarısız kurulum `--force` ile (canlıda değil) yeniden denenir.

Etkileşimsiz (betik/CI): tüm seçenekleri verin ve `--no-interaction` ekleyin. **Şifreler seçenek olarak alınmaz** (kabuk geçmişine düşer); yönetici için bir kez gösterilen, 60 dakika geçerli "şifre belirle" bağlantısı yazdırılır.

```bash
php artisan store:install --no-interaction --code=tesbih --name="Tesbih Mağazası" --url=https://tesbih.example \
  --theme=sade --order-prefix=TSB --admin-path=yonetim-x7k2 --admin-name="Ad Soyad" --admin-email=kisi@example.com
```

4. Panelden: ödeme anahtarları, yasal metinler (hukukçu), satıcı bilgileri, e-posta adresleri, Turnstile.
5. Denetim:

```bash
php artisan store:doctor
```

`store:doctor` ortamı (PHP/eklentiler, anahtar, hata ayıklama, HTTPS, yazma izinleri, derleme), altyapıyı (veritabanı, önbellek, kuyruk, e-posta, **zamanlayıcının çalıştığını**, Horizon), kurulumu, güvenliği (Süper Admin, geliştirme hesabı, 2FA, oturum çerezi, HSTS, Turnstile, yedek şifresi ve uzak hedef) ve mağazayı (kartla ödeme, yasal metinler, satıcı bilgileri, dizinleme) denetler. **Canlıda** yayın engelleri hata sayılır ve komut başarısız döner (dağıtım iş akışı bunu kullanır). `--json` makine okur çıktı verir.

## Sunucu bileşenleri (site başına)

| Bileşen | Şablon | Not |
|---|---|---|
| Web sunucusu | `deploy/nginx.conf.example` | Kök `…/current/public`; `/build/` 1 yıl değişmez önbellek; `.env`/`.git` kapalı; `$realpath_root` |
| PHP | `deploy/php.ini.example` | OPcache (`validate_timestamps=0` → dağıtımda FPM yeniden yüklenir), `expose_php=Off` |
| Kuyruk | `deploy/horizon.supervisor.conf.example` | Horizon `default` + `media` gözetmenleri; Forge/Ploi "Daemon" |
| Zamanlayıcı | `deploy/crontab.example` | Her dakika `schedule:run`; Forge/Ploi "Scheduler" |
| Yedek | `config/backup.php` | `BACKUP_ARCHIVE_PASSWORD`, `BACKUP_DISKS` (uzak hedef zorunlu) |

## Dağıtım (sıfır kesinti)

`deploy/deploy.sh` her site için:

```
$SITE_PATH/
  repo/                  # git aynası
  releases/20261201…/    # her dağıtım yeni klasör
  shared/.env, shared/storage/
  current -> releases/<son>
```

1. Kaynağı yeni sürüm klasörüne çıkarır, `.env` ve `storage`'ı paylaşılan klasöre bağlar.
2. `composer install --no-dev`, `npm ci && npm run build`.
3. `php artisan store:update`: migration, `optimize`, Horizon işçilerini yeniler (`horizon:terminate` → supervisor yeniden başlatır), sürümü kaydeder.
4. `current` bağlantısını **atomik** olarak yeni sürüme çevirir, (verilmişse) PHP-FPM'i yeniden yükler, son 5 sürümü saklar.
5. Geri alma: `deploy/deploy.sh rollback` (bir önceki sürüme döner).
6. GitHub iş akışı ardından `/up` sağlık kontrolü, `store:doctor` ve **`deploy/smoke.sh`** (kritik sayfalar, gizli yollar, güvenlik başlıkları) çalıştırır; biri başarısızsa site otomatik geri alınır.

**Tema ve eklentiler (Faz 21–22):** panelden/CLI'dan kurulan temalar (`storage/app/themes`) ve eklentiler (`storage/app/plugins`) paylaşılan `storage`'da durur, dağıtımda kaybolmaz. `store:update` içindeki `migrate` etkin eklentilerin yeni migration'larını da çalıştırır (eklenti sağlayıcısı migration yolunu kaydeder). Etkin eklenti listesi veritabanındadır; tüm sunucular aynı listeyi kullanır. Kurulan eklenti/tema dosyaları birden çok uygulama sunucusunda paylaşılan diskte olmalıdır. Bir eklenti siteyi açılmaz hâle getirirse: `PLUGINS_SAFE_MODE=true` + `php artisan config:cache`, ardından `php artisan plugin:disable {slug}` ([PLUGINS.md](PLUGINS.md)).

Canlı `.env` şablonu: `deploy/env.production.example`. Yedekten geri yükleme ve aylık tatbikat (`store:restore-drill`): [RUNBOOK-RESTORE.md](RUNBOOK-RESTORE.md). İlk sitenin yayın sırası: [LAUNCH.md](LAUNCH.md).

```bash
SITE_PATH=/home/tesbih/site REPO=git@github.com:kurum/magaza.git RELOAD_FPM="sudo -S service php8.6-fpm reload" deploy/deploy.sh
```

**Forge / Ploi:** "zero-downtime deployment" özelliği aynı düzeni kurar; dağıtım betiği alanına yalnızca bağımlılık kurulumu, `npm run build` ve `php artisan store:update` yazılır.

### Migration kuralı: genişlet → daralt

Migration `current` değişmeden **önce** çalışır; eski kod birkaç saniye yeni şemayla çalışır ve geri alma şemayı geri almaz. Bu yüzden:

- Sütun/tablo **eklemek** serbesttir (boş bırakılabilir veya varsayılanlı).
- Sütun **silmek/yeniden adlandırmak** iki sürümde yapılır: önce kod sütunu kullanmayı bırakır, sonraki sürümde migration siler.
- Uzun süren veri dönüşümleri migration'da değil kuyruk işinde.

## Çekirdek güncellemesini sitelere dağıtmak

- Sürüm: `config/store.php` → `core_version` (semver) her sürümde artırılır, `CHANGELOG.md`'ye yazılır, git etiketi atılır (`v1.0.0`).
- **GitHub Actions → Deploy** (`.github/workflows/deploy.yml`, elle tetiklenir): dal/etiket ve **halka** seçilir.
  - `deploy/sites.json` (örnek: `deploy/sites.example.json`) siteleri ve halkalarını tanımlar: **1 = pilot** (ör. tesbih), **2 = diğerleri**.
  - Her site bir GitHub **Environment**'tır; gizli değerler orada: `SSH_HOST`, `SSH_USER`, `SSH_KEY`, `SITE_PATH`, `SITE_URL`, `REPO`, isteğe bağlı `RELOAD_FPM`. Environment'a onaylayıcı eklenirse her site için onay istenir.
  - Siteler **sırayla** dağıtılır; her siteden sonra `/up` sağlık kontrolü ve `store:doctor`. Başarısızlıkta o site **otomatik geri alınır** ve kalan siteler dağıtılmaz.
- Önerilen akış: CI yeşil → etiket → halka 1 → birkaç saat izleme → halka 2.

## Barındırma seçenekleri

| Seçenek | Ne zaman |
|---|---|
| **Laravel Forge** veya **Ploi** | Başlangıç için önerilen; site izolasyonu, TLS, daemon, zamanlayıcı ve sıfır kesinti yerleşik (Ploi daha uygun fiyatlı) |
| Yalın VPS + `deploy/deploy.sh` + GitHub Deploy | Panel ücreti istemeyenler |
| Docker (FrankenPHP) + Kamal/Coolify | 5+ site veya Octane kararından sonra (ertelendi, K-081) |

## Tek kurulumda çok mağaza (ileri aşama)

Şu an her site ayrı kurulum (K-004). Site sayısı çok artarsa `stancl/tenancy` ile alan adına göre kiracı (tenant) modeline geçiş planlanabilir; `STORE_CODE` önekleri, `sites/{kod}` ezmeleri ve site başına ayarlar bu geçişi kolaylaştıracak şekilde tasarlandı (K-082).
