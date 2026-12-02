# Faz Uygulama Planları

Her faz için ayrıntılı uygulama planı: veri modeli, dosya listesi, işaret kutulu adımlar, test planı, güvenlik notları, kabul kriterleri ve açık sorular.
Ana yol haritası: [../PLAN.md](../PLAN.md) · Bekleyen kararlar: [ACIK-KARARLAR.md](ACIK-KARARLAR.md)

| Faz | Plan | Öne çıkanlar |
|---|---|---|
| 3 | [Yönetim paneli](faz-03-yonetim-paneli.md) | Filament 5, `/yonetim`, zorunlu 2FA, ayar sayfaları, `store:make-admin` |
| 4 | [Katalog](faz-04-katalog.md) | 16 tablo; her üründe en az 1 varyant; stok hareket kaydı; fiyat geçmişi; tesbih özellikleri |
| 5 | [Tema sistemi](faz-05-tema-sistemi.md) | `ThemeManager`, `theme.json` şeması, CSS değişkenleri, bölüm tabanlı ana sayfa, Sade + Zarif |
| 6 | [Sepet ve checkout](faz-06-sepet-checkout.md) | DB sepet, tek fiyat noktası `CartPricer`, kilitli `PlaceOrderAction`, sözleşme snapshot'ı |
| 7 | [Ödeme](faz-07-odeme.md) | `PaymentGateway` + iyzico/PayTR/havale/kapıda; imzalı ve idempotent callback; çift ödeme koruması |
| 8 | [Sipariş](faz-08-siparis.md) | 8 durumlu durum makinesi, kısmi gönderi, iade/değişim, PDF |
| 9 | [Müşteri hesabı](faz-09-musteri-hesabi.md) | Ayrı `customers` tablosu ve guard, Fortify, KVKK veri indirme/silme |
| 10 | [Kampanya ve kupon](faz-10-kampanya-kupon.md) | Kendi kural motoru, birleşebilirlik kuralları, `Money::allocate` ile KDV doğru dağıtım |
| 11 | [İçerik ve SEO](faz-11-icerik-seo.md) | Sitemap, schema.org, otomatik 301, Merchant/Meta beslemeleri, onaya bağlı analitik |
| 12 | [Bildirimler](faz-12-bildirimler.md) | Kuyrukta, transaction sonrası gönderim; SMS sürücüleri (Netgsm, İleti Merkezi) |
| 13 | [Yasal uyum](faz-13-yasal-uyum.md) | Sürümlü yasal metinler, rıza kaydı, çerez bandı, İYS, 30 gün en düşük fiyat |
| 14 | [Güvenlik](faz-14-guvenlik.md) | CSP (nonce), güvenlik başlıkları, Turnstile, rate limit, şifreli yedek |
| 15 | [Performans](faz-15-performans.md) | Sorgu bütçesi testleri, yanıt önbelleği, AVIF/WebP, CDN, Octane kriterleri |
| 16 | [Test ve CI](faz-16-test-ci.md) | GitHub Actions (MySQL+Redis), arch testleri, %80 domain kapsamı, gitleaks |
| 17 | [Çoklu site dağıtımı](faz-17-coklu-site-dagitim.md) | `store:install` sihirbazı, staging → kanarya → tüm siteler, tenancy geçiş yolu |
| 18 | [Yayına alma](faz-18-yayina-alma.md) | DNS/SPF/DKIM/DMARC, yedek geri yükleme provası, yayın günü runbook'u |
| 19 | [Kalan kod işleri](faz-19-kalan-kod-isleri.md) | Çapraz satış, dışa aktarma, kademeli indirim, API ile iade, müşteri 2FA, Larastan 7 |
| 20 | [Gelişmiş kurulum](faz-20-web-kurulum.md) | `/kurulum` sihirbazı, tek kullanımlık belirteç, `install.json`, kurulum API'si, `AGENTS.md` |
| 21 | [Tema sistemi v2](faz-21-tema-sistemi-v2.md) | Kancalar, `theme.php`, şablon hiyerarşisi, bölgeler/bloklar, menü konumları, canlı önizleme, zip tema |
| 22 | [Eklenti sistemi](faz-22-eklenti-sistemi.md) | `plugins/`, yaşam döngüsü, sürücü genişleme noktaları, güvenli mod |

> Planlar ajanlarla hazırlandı. "Doğrulanacak" işaretli API ve mevzuat ayrıntıları ilgili faz başlarken resmi kaynaktan kontrol edilir. Yasal içerikler hukuki tavsiye değildir.
