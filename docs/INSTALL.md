# Kurulum Rehberi (insan ve yapay zekâ ajanı için)

> Tek kaynak: yeni bir mağaza sitesini kurmanın üç yolu, beklenen çıktılar ve doğrulama. Sunucu bileşenleri ve dağıtım: [DEPLOY.md](DEPLOY.md) · Yayına alma: [LAUNCH.md](LAUNCH.md).

## 0. Ön koşullar

| Bileşen | Sürüm | Not |
|---|---|---|
| PHP | 8.3+ (8.6 önerilir) | eklentiler: intl, bcmath, gd, pdo_mysql, mbstring, exif, sodium, fileinfo, zip, curl, openssl |
| MySQL / MariaDB | 8.0+ / 10.6+ | boş veritabanı + yalnızca ona yetkili kullanıcı |
| Redis | 6+ | önerilir (yoksa dosya oturumu + veritabanı kuyruğu) |
| Node.js | `.nvmrc` | yalnızca derleme için (`npm ci && npm run build`) |
| Web sunucusu | nginx | `deploy/nginx.conf.example` |

Boş Ubuntu 24.04 sunucuda hepsini kuran betik: `sudo bash deploy/provision-ubuntu.sh --domain=ornek.com --site=tesbih` (önce `--dry-run` ile ne yapacağını görün).

Kodu sunucuya aldıktan sonra her yolda ortak:

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
```

## 1. Web sihirbazı (teknik olmayan kişi)

```bash
php artisan store:install-token
```

Çıktıdaki belirteci `https://<alan-adi>/kurulum` adresinde girin. Ekranlar: gereksinimler (eksik için kopyalanabilir düzeltme komutu) → veritabanı ve Redis (bağlantı denenir) → mağaza bilgileri → tema → yönetici → isteğe bağlı (demo veri, kategori ağacı, SMTP + deneme e-postası, Turnstile) → kurulum (adım adım, yarıda kalırsa "Tekrar dene") → tamamlandı (panel adresi, kalan uyarılar, parolasız `install.json` indirme).

- Belirteç **bir kez** gösterilir; diskte yalnızca özeti durur. Kurulum bitince sihirbaz ve API **kalıcı olarak 404** olur (K-087).
- Ödeme anahtarları sihirbazda alınmaz; panelden girilir.

## 2. Yapılandırma dosyası (yapay zekâ ajanı, betik, CI)

Şema: [install.schema.json](install.schema.json) · Örnek: [`deploy/install.example.json`](../deploy/install.example.json). **Parolalar dosyaya yazılmaz**; `*_env` alanı ortam değişkeninin adını verir.

```bash
export DB_PASSWORD='…' INSTALL_ADMIN_PASSWORD='…' REDIS_PASSWORD='…'
php artisan store:install --config=install.json --dry-run --json   # hiçbir şey yazmaz: girdi + bağlantı denetimi + adım planı
php artisan store:install --config=install.json --json              # kurulum
php artisan store:doctor --json                                     # doğrulama
```

| Çıkış kodu | Anlamı | Ne yapılmalı |
|---|---|---|
| 0 | Başarılı | `store:doctor` |
| 1 | Bir kurulum adımı başarısız | `steps[].message`'daki hatayı gider, **aynı komutu tekrar** çalıştır (tamamlanan adımlar atlanır) |
| 2 | Girdi ya da bağlantı hatası | `errors[]`'ı düzelt |

`--json` çıktısı: `{"ok": bool, "steps": [{"step", "label", "status": "done|skipped|failed|planned", "message"}], "admin_url", "admin_password_reset_url", "summary"}`. `admin.password_env` verilmezse yöneticiye **tek kullanımlık şifre belirleme bağlantısı** üretilir (60 dk).

## 3. Kurulum API'si (sunucuya SSH'sız erişen ajan)

Sunucuda bir kez belirteç üretilir (`store:install-token`) ya da `.env`'e en az 24 karakterlik `INSTALL_TOKEN` yazılır. Tüm istekler `Authorization: Bearer <belirteç>`; gövde `install.json` biçimi, API'de `password` alanları doğrudan verilebilir (HTTPS şart).

```bash
curl -s https://<alan-adi>/kurulum/api/status -H "Authorization: Bearer $TOKEN"
curl -s https://<alan-adi>/kurulum/api/check   -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -d @install.json
curl -s https://<alan-adi>/kurulum/api/install -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -d @install.json
```

| Uç | Ne yapar | Başarı |
|---|---|---|
| `GET /kurulum/api/status` | kurulu mu, gereksinimler (`fix` komutlarıyla), adım ilerlemesi | 200 |
| `POST /kurulum/api/check` | girdi doğrulama + veritabanı/Redis bağlantı denemesi, yazmaz | 200 (hata: 422) |
| `POST /kurulum/api/install` | ortamı yazar, adımları çalıştırır | 200 (adım hatası: 500, tekrar edilebilir) |

Yanıtlar gizli değer içermez. Kurulumdan sonra tüm uçlar 404; `INSTALL_TOKEN`'ı `.env`'den silin. Dakikada 30 istek sınırı.

## 4. Doğrulama

```bash
php artisan store:doctor            # "hata" satırı olmamalı (canlıda uyarılar da gözden geçirilir)
bash deploy/smoke.sh https://<alan-adi> <panel-yolu>
```

Ardından zamanlayıcı (cron) ve Horizon: [DEPLOY.md](DEPLOY.md) → "Sunucu bileşenleri".

## 5. Sık sorunlar

| Belirti | Neden | Çözüm |
|---|---|---|
| `/kurulum` 404 | Belirteç yok ya da site zaten kurulu | `php artisan store:install-token`; kurulu sitede güncelleme `store:update` |
| "Access denied for user" | Veritabanı kullanıcı/parolası | MySQL'de kullanıcıya veritabanı yetkisi verin |
| "Veritabanında N tablo var" | Dolu veritabanı | Boş veritabanı kullanın ya da bilinçli olarak `allow_nonempty` |
| Ön yüz derlemesi eksik | `public/build` yok | `npm ci && npm run build` |
| Redis bağlantısı kurulamadı | Redis kapalı/parola | `systemctl status redis`, ya da Redis'siz devam edin |
| Deneme e-postası gönderilemedi | SMTP | Port 587 (STARTTLS) / 465 (SSL), sağlayıcının SMTP kimliği |
| Şifre belirleme bağlantısı süresi geçti | 60 dk | `php artisan store:make-admin` ile yeni yönetici ya da panelden "şifremi unuttum" |
