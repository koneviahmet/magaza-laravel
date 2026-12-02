# Proje Dokümantasyonu

Çok siteli, tema destekli Laravel e-ticaret altyapısı. İlk kullanım: tesbih mağazası.

## Dosyalar

| Dosya | İçerik |
|---|---|
| [PLAN.md](PLAN.md) | Adım adım geliştirme planı — yapılan adımlar işaretlenir |
| [plans/](plans/README.md) | Faz 3–18 ayrıntılı uygulama planları ve [açık kararlar](plans/ACIK-KARARLAR.md) |
| [CHANGELOG.md](CHANGELOG.md) | Yapılan geliştirmelerin tarihli kaydı |
| [ARCHITECTURE.md](ARCHITECTURE.md) | Teknik mimari, teknoloji yığını, klasör yapısı |
| [DECISIONS.md](DECISIONS.md) | Mimari karar kayıtları (neden böyle yaptık) |
| [THEMES.md](THEMES.md) | Tema sistemi tasarımı ve yeni tema yazma rehberi |
| [SECURITY.md](SECURITY.md) | Güvenlik ilkeleri ve yayın öncesi kontrol listesi |
| [DEPLOY.md](DEPLOY.md) | Yeni site kurulumu, denetim, sıfır kesintili dağıtım, çekirdek güncellemesi |
| [TESTING.md](TESTING.md) | Test düzeni ve kuralları, komutlar, CI iş akışları |
| [INSTALL.md](INSTALL.md) | Kurulum: web sihirbazı, `install.json`, kurulum API'si (insan ve yapay zekâ ajanı için) — ajan talimatı: [../AGENTS.md](../AGENTS.md) |
| [LAUNCH.md](LAUNCH.md) | Yayına alma rehberi: kararlar, kurulum sırası, ürün CSV'si, yayın günü |
| [RUNBOOK-RESTORE.md](RUNBOOK-RESTORE.md) | Yedekten geri yükleme ve aylık tatbikat |
| [PERFORMANCE.md](PERFORMANCE.md) | Ölçümler, performans kuralları, canlı çalışma ortamı kontrol listesi |
| [SKILLS.md](SKILLS.md) | Geliştirmede kullanılacak Claude skill/plugin'leri |

## Kurallar

1. Plan dışı bir iş yapıldığında önce `PLAN.md`'ye eklenir, sonra yapılır.
2. Her tamamlanan adım `PLAN.md`'de `[x]` ile işaretlenir ve `CHANGELOG.md`'ye yazılır.
3. Önemli bir teknik tercih yapıldığında `DECISIONS.md`'ye kayıt düşülür.
4. Yeni modül/özellik eklendiğinde ilgili doküman güncellenir.
