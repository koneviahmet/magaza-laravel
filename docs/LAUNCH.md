# Yayına Alma Rehberi — tesbih mağazası

> Ayrıntılı plan ve gerekçeler: [plans/faz-18-yayina-alma.md](plans/faz-18-yayina-alma.md) · Sunucu ve dağıtım: [DEPLOY.md](DEPLOY.md) · Güvenlik listesi: [SECURITY.md](SECURITY.md) · Geri yükleme: [RUNBOOK-RESTORE.md](RUNBOOK-RESTORE.md)
>
> Bu belge sırayla uygulanır. **[Siz]** işaretli adımlar kullanıcıya aittir (hesap, sözleşme, anahtar, hukuki metin); kod tarafı hazırdır.

## 1. Önce verilmesi gereken kararlar

| Karar | Öneri | Neden önemli |
|---|---|---|
| Alan adı (`.com` / `.com.tr`) ve DNS erişimi | Cloudflare'e taşıma | SSL, WAF, Turnstile aynı yerde |
| Sunucu / barındırma | Forge veya Ploi + VPS (TR veya AB) | [DEPLOY.md](DEPLOY.md) → Barındırma |
| Hata izleme | **Sentry (EU bölgesi)** | PHP + tarayıcı hataları, CSP raporları; kurulum karardan sonra yapılır |
| İşlem e-postası | Postmark veya Amazon SES (eu-central-1) | Yurt dışı aktarım → KVKK aydınlatma metnine eklenir |
| Kart ödeme sağlayıcısı | iyzico ve/veya PayTR (ikisi de hazır) | Sözleşme ve canlı anahtar sizde |
| RPO / RTO hedefi | 24 saat / 2 saat | Yedek sıklığı ve tatbikat |
| Yayın tarihi | Kandil/Ramazan yoğunluğundan ≥ 2 hafta önce | Stok ve yük hazırlığı |

Açık kararların tamamı: [plans/ACIK-KARARLAR.md](plans/ACIK-KARARLAR.md).

## 2. Sunucu ve kurulum

1. **[Siz]** Sunucu, alan adı ve Cloudflare hesabı. DNS kayıtları: Faz 18 planı §3.1.
2. Sunucu bileşenleri ve `deploy/` şablonları: [DEPLOY.md](DEPLOY.md).
3. `.env`: [`deploy/env.production.example`](../deploy/env.production.example) kopyalanır, `<...>` alanları doldurulur.
4. Kurulum (demo veri **yok**):

   ```bash
   php artisan store:install --no-interaction --code=tesbih --name="…" --url=https://<alan-adi> \
     --theme=zarif --order-prefix=TSB --admin-path=<tahmin-edilmesi-zor> --admin-name="…" --admin-email=<e-posta>
   ```

   Yönetici e-postasına "şifre belirle" bağlantısı gider; ilk girişte 2FA kurulur.
5. Kategori ağacı ([`sites/tesbih/catalog/categories.php`](../sites/tesbih/catalog/categories.php) — listeyi önce düzenleyin):

   ```bash
   php artisan store:import-categories
   ```

6. `php artisan store:doctor` → kalan hataları kapatın (aşağıdaki adımlar çoğunu kapatır).

## 3. Ürünleri yükleme (CSV)

```bash
php artisan store:import-products --template=urunler.csv        # boş şablon
php artisan store:import-products urunler.csv --images=fotograflar --dry-run   # önce deneme
php artisan store:import-products urunler.csv --images=fotograflar             # yaz
```

- Excel'de **UTF-8 CSV** olarak kaydedin; `;` veya `,` ayraç otomatik algılanır. En fazla 5.000 satır.
- **Kimlik SKU'dur.** Aynı dosyayı tekrar yüklemek ürünleri günceller (yeni ürün açmaz). Boş hücre mevcut değeri korur.
- Deneme kipi tüm satırları gerçek kurallardan geçirir, hataları satır numarasıyla listeler ve hiçbir şey yazmaz.

| Kolon | Zorunlu | Açıklama |
|---|---|---|
| `sku` | ✔ | Harf/rakam/`.`/`_`/`-`, büyük harfe çevrilir. Örn. `TSB-KHR-0001` |
| `name` | yeni üründe | Ürün adı |
| `category` | yeni üründe | Kategori slug'ı (`damla-kehribar`) veya yolu (`Tesbihler > Kehribar Tesbihler > Damla Kehribar`) |
| `extra_categories` | | Ek kategoriler, `\|` ile ayrılır |
| `brand` | | Marka adı (yoksa oluşturulur) |
| `price` | yeni üründe | `1.450,00` veya `1450.00` |
| `sale_price` | | İndirimli fiyat (fiyattan küçük). Kaldırmak için `-` |
| `stock` | | Stok adedi. Güncellemede fark "İçe aktarma" stok hareketi olarak yazılır |
| `vat_rate` | | KDV oranı (ayarlardaki oranlardan biri; boşsa varsayılan) |
| `weight_grams`, `barcode` | | |
| `short_description`, `description` | | Açıklama HTML olabilir (güvenli etiketler dışındakiler temizlenir) |
| `meta_title`, `meta_description` | | SEO |
| `is_featured`, `publish` | | `evet`/`1`. `publish` ürünü yayınlar (ya da komutta `--publish`) |
| `images` | | Görsel klasöründeki dosya adları, `\|` ile. Boşsa `SKU.jpg`, `SKU-2.jpg`… otomatik eşleşir |
| `attr:<kod>` | | Ürün özelliği: `attr:material`, `attr:bead_count`, `attr:bead_shape`, `attr:color`, `attr:imame_type`, `attr:tassel_type`, `attr:weight`, `attr:handmade`, `attr:origin`, `attr:certified`. Seçenekli özelliklerde paneldeki etiket (`Damla Kehribar`), çoklu seçimde `\|` |

Notlar:

- Görseller yalnızca **dosyadan** alınır, URL'den indirilmez (K-024). jpg/png/webp, ürün başına en fazla 20; ürünün görseli zaten varsa yenileri eklenmez (tekrar yüklemede çoğalmaz).
- Varyantlı ürünler (ör. boncuk ölçüsü × püskül rengi) panelden oluşturulur; CSV'de o varyantın SKU'su verilirse yalnızca **fiyat ve stok** güncellenir — toplu fiyat güncellemesi için kullanılabilir.
- Bilinmeyen kategori, özellik değeri veya kolon hata verir (yazım hatasıyla yeni kayıt açılmaz). Eksik değerler panelden eklenir.
- Fotoğraf standardı: nötr zemin, ≥ 2000 px, ürün başına 4–8 görsel, dosya adı = SKU.

## 4. Panelden yapılacaklar [Siz]

- [ ] **Satıcı bilgileri** (Ayarlar → Yasal): unvan, MERSİS, vergi dairesi/no, adres, KEP, telefon, ETBİS numarası
- [ ] **Yasal metinler** (hukukçu onaylı) taslaktan yayına: ön bilgilendirme, mesafeli satış, KVKK aydınlatma, çerez politikası, iptal/iade, kullanım koşulları, ticari ileti onayı
- [ ] **Ödeme** (Ayarlar → Ödeme): sağlayıcı seçimi ve **canlı anahtarlar** — yalnızca siz girersiniz; sohbete, e-postaya, depoya yazılmaz. Sağlayıcı panelinde bildirim adresi: `https://<alan-adi>/odeme/bildirim/{iyzico|paytr}`
- [ ] **Kargo** yöntemleri, ücretleri, ücretsiz kargo eşiği, takip bağlantısı şablonları
- [ ] **Tema**: logo, renkler, yazı tipi, ana sayfa bölümleri; kontrast kontrolü
- [ ] **Sayfalar**: Hakkımızda, İletişim, SSS, Kargo ve teslimat; menüler
- [ ] **E-posta / SMS** ayarları ve test gönderimi (her şablon)
- [ ] **Turnstile** anahtarları (`.env`); **SEO → dizinlemeye izin ver** (yalnızca yayın günü)
- [ ] Ek yönetici hesapları (her birinde 2FA); `admin@admin.com` geliştirme hesabı canlıda **yok**

## 5. Dış kayıtlar [Siz]

ETBİS (e-ticaret sitesi bildirimi), VERBİS değerlendirmesi, İYS (ticari ileti izinleri), e-Arşiv entegratörü, işlem e-postası alan adı doğrulaması (SPF tek kayıt `-all`, DKIM, DMARC `p=none` ile başlar), Google Search Console ve Analytics (çerez onayına bağlı).

## 6. Yayın öncesi son kontrol (T-3 → T-1)

```bash
php artisan store:doctor                       # canlıda 0 hata
php artisan backup:run && php artisan store:restore-drill --import    # yedek + tam geri yükleme provası
bash deploy/smoke.sh https://<alan-adi> <admin-yolu>                  # sayfalar, gizli yollar, başlıklar
```

- [ ] [SECURITY.md](SECURITY.md) → "Yayın öncesi kontrol listesi" tamamı
- [ ] Faz 18 planı §5 birleşik kontrol listesi (SSL Labs A+, securityheaders A+, mail-tester ≥ 9/10, Lighthouse mobil ≥ 90)
- [ ] Rastgele 20 üründe fiyat/stok/görsel/kargo kontrolü
- [ ] Geri dönüş kararını kimin vereceği belli

## 7. Yayın günü

| Zaman | Adım | Geri dönüş tetikleyicisi |
|---|---|---|
| 09:00 | `backup:run`; doğru etiketin canlıda olduğunu doğrula | — |
| 09:15 | Erişim korumasını kaldır, SEO dizinlemeyi aç | — |
| 09:30 | `deploy/smoke.sh` + elle akış: ana sayfa → kategori → ürün → sepet → havale ile sipariş; kayıt, giriş, şifre sıfırlama e-postası | Kritik akış çalışmıyor |
| 10:00 | **[Siz]** kendi kartınızla küçük tutarlı alışveriş + tam iade | Ödeme / bildirim gelmiyor |
| 10:30 | Search Console doğrulama, site haritası gönderimi | — |
| Gün boyu | Hata izleme, Horizon, uptime ekranları açık | 5 dk'da > 20 hata, ödeme başarısı < %90 |

**Geri dönüş:** kod sorunu → `deploy.sh rollback` · ödeme sorunu → kartla ödemeyi panelden kapat, havale açık kalsın · veri sorunu → [RUNBOOK-RESTORE.md](RUNBOOK-RESTORE.md).

## 8. Yayın sonrası

| Zaman | Kontrol |
|---|---|
| T+1 | Hata listesi temiz, ilk gerçek siparişler uçtan uca, gece yedeği çalıştı |
| T+7 | Core Web Vitals, kuyruk birikimi, DMARC raporları, Search Console kapsam hataları |
| T+14 | DMARC `p=quarantine; pct=25` |
| T+30 | Aylık geri yükleme tatbikatı (otomatik) + `--import` provası, HSTS preload, güvenlik incelemesi tekrarı |
