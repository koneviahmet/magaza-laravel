# Yapay zekâ ajanları için

Bu depo çok siteli bir Laravel e-ticaret altyapısıdır. Geliştirme kuralları: [CLAUDE.md](CLAUDE.md). Bu dosya **kurulum** yapacak ajanlar içindir.

## Bir mağazayı kurmak

1. Önce [docs/INSTALL.md](docs/INSTALL.md)'yi baştan sona okuyun; üç yol (web sihirbazı, `install.json`, kurulum API'si) ve çıkış kodları orada.
2. Boş sunucudaysanız: `sudo bash deploy/provision-ubuntu.sh --dry-run …` ile planı gösterin, kullanıcı onaylarsa çalıştırın.
3. Tercih edilen yol: `install.json` + `php artisan store:install --config=install.json --dry-run --json`, sonra `--dry-run` olmadan. Şema: [docs/install.schema.json](docs/install.schema.json).
4. Doğrulama: `php artisan store:doctor --json` — `"status": "hata"` olan satır kalmamalı. Sonra `bash deploy/smoke.sh https://<alan-adi>`.

## Kurallar

- **Gizli değerleri** (veritabanı, Redis, SMTP parolaları, yönetici parolası, kurulum belirteci) sohbete, commit'e, `install.json`'a, log'a yazmayın; ortam değişkeniyle (`*_env`) verin.
- **Ödeme sağlayıcı anahtarlarını girmeyin**; mağaza sahibi yönetim panelinden girer (Ayarlar → Ödeme).
- Canlı ortamda `--force`, `store:install-token --reopen`, demo veri kullanmayın.
- Bir adım başarısız olursa aynı komutu tekrar çalıştırın; tamamlanan adımlar atlanır. Veritabanını silmeyin.
- Belirsizlikte (alan adı, yönetici e-postası, tema, panel yolu) kullanıcıya sorun; tahmin etmeyin.
- Kurulumdan sonra kullanıcıya bildirin: panel adresi, (varsa) tek kullanımlık şifre belirleme bağlantısı, `store:doctor` uyarıları, [docs/LAUNCH.md](docs/LAUNCH.md)'deki kullanıcıya ait adımlar.
