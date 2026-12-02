# Geri Yükleme Runbook'u

> Veri kaybı, bozulma veya sunucu kaybında izlenecek adımlar. Ayrıntılı yedek yapılandırması: [SECURITY.md](SECURITY.md) → Yedek · Dağıtım: [DEPLOY.md](DEPLOY.md).
> Bu belge **ekran görüntüsüz**, yalnızca komutlarla yazılmıştır; olay anında yukarıdan aşağı uygulanır.

## 0. Hedefler ve sorumlular

| | Değer | Not |
|---|---|---|
| **RPO** (kabul edilen en fazla veri kaybı) | 24 saat (gece 01:30 yedeği) | Hedef kullanıcıyla netleşince güncellenir (ACIK-KARARLAR) |
| **RTO** (geri dönüş süresi) | _ilk tatbikatta ölçülecek_ | `store:restore-drill --import` süresi + medya kopyası + doğrulama |
| Yedek parolası | Parola yöneticisi (`BACKUP_ARCHIVE_PASSWORD`) | **En az iki kişide** bulunmalı; yedekle aynı yerde saklanmaz |
| Uzak yedek erişimi | S3/R2 kova anahtarları | İkinci kişide de bulunmalı |
| Geri dönüş kararı | _kullanıcı belirler_ | Yayın günü runbook'u: [LAUNCH.md](LAUNCH.md) |

## 1. Düzenli tatbikat (ayda bir — zorunlu)

Zamanlayıcı her ayın 1'inde `store:restore-drill` çalıştırır: en yeni yedeği uzak diskten indirir, parolayla açar, arşiv bütünlüğünü ve döküm içindeki kritik tabloları (siparişler, ödemeler, müşteriler, ürünler, yasal metin sürümleri, rıza kayıtları, ayarlar) doğrular, çözülmüş dosyaları siler. Sonuç `store:doctor`'da "Geri yükleme tatbikatı" olarak görünür (35 günden eskiyse uyarı).

Üç ayda bir **tam yükleme** elle yapılır:

```bash
# Bir kez: boş, ayrı bir veritabanı ve yalnızca ona yetkili kullanıcı (asla canlı veritabanı değil)
mysql -u root -p -e "CREATE DATABASE tesbih_drill CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
# .env: DRILL_DB_DATABASE=tesbih_drill (gerekirse DRILL_DB_USERNAME / DRILL_DB_PASSWORD)

php artisan store:restore-drill --disk=s3 --import
```

Komut dökümü yükler, kritik tabloların satır sayılarını canlı sayılarla yan yana gösterir (fark ≈ yedekten bu yana gelen siparişler), süreyi yazar ve tatbikat veritabanını boşaltır. Süreyi bu belgedeki **RTO** satırına, yedeğin yaşını **RPO** satırına işleyin.

## 2. Olay anında: karar

| Durum | Yapılacak |
|---|---|
| Kod hatası (yeni sürümden sonra) | **Geri yükleme değil**, sürüm geri alma: `deploy.sh rollback` ([DEPLOY.md](DEPLOY.md)) |
| Ödeme sağlayıcısı sorunu | Panelden kartla ödemeyi geçici kapat; havale/EFT açık kalsın |
| Yanlışlıkla silinen tek kayıt | Tam geri yükleme yapmayın: §4'teki yöntemle dökümden yalnızca o satırları çıkarın |
| Veritabanı bozuldu / sunucu kayboldu | §3 tam geri yükleme |

## 3. Tam geri yükleme

1. **Bakım moduna al** (yeni sipariş gelmesin):

   ```bash
   cd /var/www/tesbih/current && php artisan down --retry=60
   ```

2. **Yedeği seç ve indir** (uzak diskten; sunucu kaybolduysa yeni sunucuda Faz 17 kurulumu yapılmış olmalı):

   ```bash
   php artisan backup:list
   mkdir -p ~/restore && cd ~/restore
   # R2/S3: aws s3 cp s3://<kova>/<APP_NAME>/<tarih>.zip . --endpoint-url <AWS_ENDPOINT>
   # yerel kopya: cp /var/www/tesbih/shared/storage/app/backups/<APP_NAME>/<tarih>.zip .
   ```

3. **Aç** (parola parola yöneticisinden; komut geçmişine yazılmaması için `-P` yerine sorulsun):

   ```bash
   7z x <tarih>.zip -orestore   # parolayı sorar (AES-256 arşiv; unzip desteklemeyebilir)
   ls restore/db-dumps/          # mysql-<veritabanı>.sql
   ```

4. **Mevcut (bozuk) veritabanının kopyasını al** — geri yükleme kötü giderse geri dönmek için:

   ```bash
   mysqldump --single-transaction <veritabanı> | gzip > before-restore-$(date +%F-%H%M).sql.gz
   ```

5. **Veritabanını yükle:**

   ```bash
   mysql <veritabanı> < restore/db-dumps/mysql-<veritabanı>.sql
   ```

6. **Medyayı geri koy:**

   ```bash
   rsync -a restore/var/www/tesbih/shared/storage/app/public/ /var/www/tesbih/shared/storage/app/public/
   cd /var/www/tesbih/current && php artisan storage:link
   php artisan media-library:regenerate --only-missing
   ```

   (Arşivdeki yol, yedeğin alındığı sunucunun mutlak yoludur; `ls -R restore | head` ile kontrol edin.)

7. **Uygulamayı yenile ve doğrula:**

   ```bash
   php artisan migrate --force          # yedek eski bir sürümdense eksik migration'lar
   php artisan optimize:clear && php artisan optimize
   php artisan horizon:terminate
   php artisan store:doctor
   php artisan up
   bash deploy/smoke.sh https://<alan-adi>
   ```

8. **Elle kontrol:** panel girişi, son siparişler listesi, bir sipariş detayı, ürün sayfası, sepete ekleme.

9. **Kayıp aralığı kapat:** yedek zamanı ile olay arasındaki siparişler veritabanında yoktur. Ödeme sağlayıcı panelinden (iyzico/PayTR) bu aralıktaki ödemeleri listeleyin; e-posta "Sipariş alındı" bildirimlerinden sipariş içeriklerini çıkarın ve müşterilerle iletişime geçin.

10. **Temizlik:** `rm -rf ~/restore` (çözülmüş kişisel veri diskte bırakılmaz). Olayı tarih, neden, süre (RTO) ve kayıp aralığıyla CHANGELOG'a yazın; KVKK açısından veri ihlali değerlendirmesi gerekiyorsa (72 saat bildirim süresi) hukukçuya danışın.

## 4. Tek kayıt kurtarma

Dökümü **tatbikat veritabanına** yükleyip (§1 `--import` yerine elle `mysql tesbih_drill < dump.sql`) gereken satırları oradan seçin; canlıya yalnızca o satırları `INSERT` edin. İş bitince `tesbih_drill` veritabanını boşaltın.
