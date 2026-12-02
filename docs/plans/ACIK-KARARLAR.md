# Açık Kararlar

Planlardan toplanan, kullanıcının vermesi gereken kararlar. Karar verilince [../DECISIONS.md](../DECISIONS.md)'ye kayıt düşülür ve buradan işaretlenir.

## Faz 3'ten önce gerekli

- [x] **Müşteriler ayrı tabloda mı?** → **Ayrı tablo** (K-012, 2026-11-29). Faz 6 ve 8 planları güncellendi.
- [ ] `ViewCatalog` ve `ModerateReviews` yetkileri eklensin mi? (Öneri: evet)
- [x] Yönetici, başka bir kullanıcıyı Yönetici rolüne atayabilsin mi? → **Öneriyle ilerlendi: yalnızca Süper Admin** (K-016; değiştirilebilir)
- [ ] Laravel Boost kurulsun mu? (bkz. SKILLS.md)

## Faz 4 (katalog)

- [x] Ürün/kategori slug'ı dile göre çevrilebilir olsun mu? → **Hayır, yalnızca Türkçe** (K-018)
- [x] CSV içe aktarmada görseller URL'den indirilsin mi? → **Hayır** (K-024)

## Faz 6–8 (sepet, ödeme, sipariş)

- [ ] Fatura için TCKN toplanacak mı? (e-Arşiv için gerekebilir)
- [ ] Gümüş/altın tesbihlerde taksit kısıtı olacak mı?
- [ ] Taksit vade farkını müşteri mi mağaza mı üstlenecek?
- [x] Kart sağlayıcısı → **ikisi de hazır, panelden seçilir** (K-041)
- [ ] iyzico / PayTR mağaza hesabı ve **sandbox/test anahtarlarının** panele girilip gerçek bir test ödemesiyle doğrulanması
- [ ] iyzico'ya TCKN alınmadığında gönderilecek kimlik numarasının iyzico ile teyidi
- [ ] Kapıda ödeme ücreti (şu an 29,90 ₺) ve üst sınırı (10.000 ₺)
- [ ] Havale indirimi uygulanacak mı?
- [ ] e-Arşiv/e-Fatura entegratörü hangisi olacak? (Paraşüt, Logo, Mikro...)
- [x] PDF kütüphanesi → **şimdilik yok; yazdırılabilir HTML** (K-045). Resmî fatura e-Arşiv entegratöründen gelecek.
- [ ] İl/ilçe/mahalle veri setinin kaynağı ve lisansı — **81 il eklendi; ilçe şimdilik serbest metin (K-031)**
- [ ] Sözleşme şablonlarının (ön bilgilendirme, mesafeli satış) hukukçu tarafından onaylanması — **taslak olarak eklendi**
- [ ] Cayma süresi ve iade kargo ücreti politikası (şu an 14 gün, panelden değişir) — hukukçu teyidi
- [ ] Kargo firmalarının takip bağlantısı şablonlarının panele girilmesi (firmalardan teyitli adresler)
- [ ] Hızlı kargonun ve hediye paketinin varsayılan ücretleri (şu an 99,90–149,90 ₺ ve 49 ₺, panelden değişir)

## Faz 9–13 (müşteri, kampanya, içerik, bildirim, yasal)

- [ ] **Tüm yasal metinlerin içeriği** (hukukçu) — panelden yayınlanacak
- [ ] Saklama süreleri: iletişim mesajları (730), terk edilmiş sepet (90), ödeme oturumu (30), rıza kayıtları, bildirim kayıtları (365) — hukukçu
- [ ] Çerez onayının geçerlilik süresi (şu an 180 gün)
- [ ] "Son 30 günün en düşük fiyatı" hesap yöntemi ve hangi indirimlere uygulanacağı (kampanyalar dahil mi?)
- [ ] İYS entegrasyonu: doğrudan API mi, SMS/e-posta sağlayıcısının İYS ara yüzü mü?
- [ ] Sözleşmelerin PDF olarak eklenmesi gerekli mi (şu an HTML ek)

- [ ] Transaksiyonel e-posta servisi hangisi? (Amazon SES, Postmark, Brevo…; yurt dışı aktarım — KVKK)
- [ ] SMS sağlayıcı: Netgsm mi, İleti Merkezi mi? Onaylı gönderici adı (başlık)
- [ ] Terk edilmiş sepet hatırlatması ticari ileti mi? (şu an öyle kabul edildi — K-063)
- [ ] Bildirim gönderim kaydının saklama süresi (şu an 1 yıl)

- [ ] Banner/slider için ayrı yönetici gerekli mi, yoksa tema ana sayfa bölümleri yeterli mi?
- [ ] Ürün beslemesi Google Merchant Center'da doğrulanmalı (zorunlu alanlar, kargo/vergi ayarları Merchant tarafında)
- [ ] İletişim formu ve bülten aydınlatma metinleri (taslak) — hukukçu

- [ ] "N. ürüne indirim" en ucuz ürüne mi uygulanmalı? (şu an en ucuz — yaygın uygulama)
- [ ] Ücretsiz kargo eşiği indirim öncesi mi sonrası mı? (şu an öncesi — K-056)
- [ ] Otomatik kategori kampanyaları ürün sayfasında üstü çizili fiyat olarak gösterilecek mi? (30 gün en düşük fiyat kuralı — hukukçu)
- [ ] Bayi/toptan müşteri grubu fiyatı gerekli mi?

- [ ] Sosyal giriş (Google / Apple) açılacak mı? → Geliştirici hesapları ve anahtarlar gerekir
- [ ] Hesap silme bekleme süresi (şu an 14 gün) ve anonimleştirme sonrası siparişte kalacak alanlar — hukukçu
- [ ] Müşteri 2FA isteğe bağlı olarak sunulsun mu?
- [ ] Aydınlatma metni ve ticari ileti izni metinleri (kayıt formunda taslak) — Faz 13 / hukukçu

- [ ] Kampanya motoru müşteriye en avantajlı indirimi mi seçsin, yalnızca öncelik sırasına mı uysun? (Öneri: en avantajlı)
- [ ] Siparişte en fazla kaç kupon? (Öneri: 1)
- [ ] Otomatik kampanya fiyatları "30 günün en düşük fiyatı" geçmişine yazılsın mı?
- [ ] Terk edilmiş sepet ve yorum isteme e-postaları için İYS pazarlama izni gerekli sayılsın mı?
- [ ] İYS doğrudan mı, SMS sağlayıcısı üzerinden mi bağlansın?
- [ ] E-posta servisi ve SMS sağlayıcısı hangisi? (KVKK yurt dışı aktarım etkisi)
- [ ] Veri saklama süreleri — **hukukçu onayı gerekli**

## Faz 14–18 (güvenlik, dağıtım, yayın)

- [ ] Barındırma: Laravel Forge mu, Ploi mu, yalın VPS mi? Sunucu boyutu ve bölgesi (KVKK — yurt içi tercih?)
- [ ] Alan adı ve DNS (Cloudflare kullanılacak mı?)

- [ ] GitHub deposu (özel) açılıp ilk commit gönderilecek mi? → CI ilk kez çalışır, dal koruması ayarlanır
- [ ] `app/Domain` kapsam eşiği (ilk CI ölçümüne göre, hedef %80)
- [ ] Tarayıcı testleri için Playwright kurulumu (tarayıcı indirmesi) onayı
- [ ] Canlı PHP sürümü (CI 8.5 ve 8.6'da test ediyor; composer.json `^8.3`)

- [ ] Medya için CDN/R2 kullanılacak mı? (`MEDIA_DISK`)
- [ ] Sunucuda Imagick + libheif (AVIF) kurulabilir mi?

- [ ] Alpine'ın CSP-uyumlu sürümüne geçilip `'unsafe-eval'` kaldırılsın mı? (tema şablonlarındaki ifadelerin sadeleştirilmesi gerekir)
- [ ] Uzak yedek hedefi (S3 uyumlu servis, bölge — KVKK yurt dışı aktarım)
- [ ] Cloudflare (WAF, Turnstile, CDN) kullanılacak mı?

- [ ] Hata izleme: Sentry (AB bölgesi, öneri) mı Laravel Nightwatch mı?
- [ ] Sunucu/dağıtım: Forge, Ploi, Docker veya Deployer?
- [ ] Medya depolama: Cloudflare R2 / S3 / sunucu diski?
- [ ] GitHub uzak deposu (Faz 16 CI için gerekli)

## Faz 19–22

- [x] Temalarda PHP → **sınırlı `theme.php`** (K-085)
- [x] Zip ile tema yükleme → **var, varsayılan kapalı** (K-086)
- [x] Web kurulum erişimi → **tek kullanımlık belirteç** (K-087)
- [x] Eklenti sistemi → **ayrı faz** (K-088)
- [x] Tarayıcı testleri → **yalnızca CI'da kurulur** (yerelde indirme yok, 19.14)
- [ ] Kurulum sihirbazı İngilizce de olsun mu? (öneri: TR + EN)
- [ ] Sızmış parola denetimi (`Password::uncompromised`, haveibeenpwned k-anonimlik isteği) kurulumda açık mı? (öneri: açık, ağ yoksa atlanır)

