# Proje: Çok siteli Laravel e-ticaret altyapısı (ilk site: tesbih mağazası)

## Çalışma kuralları

- Plan: `docs/PLAN.md`. Bir adım bitince `[x]` ile işaretle, faz durumunu özet tablosunda güncelle.
- Yapılan her geliştirmeyi tarihli olarak `docs/CHANGELOG.md`'nin en üstüne yaz.
- Önemli teknik tercihleri `docs/DECISIONS.md`'ye karar kaydı olarak ekle.
- Mimari: `docs/ARCHITECTURE.md` · Tema: `docs/THEMES.md` · Güvenlik: `docs/SECURITY.md` · Performans: `docs/PERFORMANCE.md` · Test/CI: `docs/TESTING.md` · Dağıtım: `docs/DEPLOY.md` — kodla birlikte güncel tut.
- Dokümantasyon dili Türkçe; kod, sınıf ve değişken adları İngilizce.

## Kod ilkeleri

- İş mantığı `app/Domain/*/Actions` içinde; Controller/Livewire/Filament yalnızca Action çağırır.
- Para integer kuruş olarak saklanır, `Money` value object ile hesaplanır.
- Her istek FormRequest ile doğrulanır, her kaynak Policy ile korunur.
- Temalar yalnızca sunum içerir, iş mantığı içermez. Temadaki PHP yalnızca `theme.php` ile `ThemeContext` üzerinden kayıt yapar (K-085); veritabanı, Action, dış istek ve dosya yazma yasak.
- Her faz sonunda `composer ci` temiz olmalı (Pint, Rector, Larastan, Pest, audit); güvenlik incelemesi yapılmalı.
