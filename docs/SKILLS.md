# Kullanılacak Skill ve Plugin'ler

Durum: **Önerildi** — kullanıcı onayı bekleniyor. Onaylananlar kurulunca "Kuruldu" olarak işaretlenecek.

## Önerilenler

| Alan | Plugin | Yayıncı | Ne işe yarar | Ne zaman kullanılacak | Durum |
|---|---|---|---|---|---|
| Laravel | **laravel-best-practices** | Topluluk | Controller, FormRequest, Eloquent, servis sınıfları, Blade, Policy kuralları; Rector ile Laravel/PHP yükseltme | Tüm backend geliştirmede | Önerildi |
| Laravel | **LeadLens for Laravel** | Topluluk | Kıdemli geliştirici gözüyle inceleme: güvenlik, sorgu performansı, mimari, testler | Her faz sonunda kod incelemesi | Önerildi |
| Güvenlik | **Security Guidance** | Anthropic | Kod yazılırken anlık uyarı (hook): injection, XSS, SSRF, gömülü gizli anahtar ve 25+ açık türü | Sürekli (arka planda) | Önerildi |
| Güvenlik | **Claude Security plugin** | Anthropic | Derin güvenlik taraması, tehdit modeli, saldırı yüzeyi analizi, yama önerisi | Faz 7 (ödeme), Faz 14 ve yayın öncesi | Önerildi |
| Tasarım | **frontend-design** | Anthropic | Özgün, kaliteli arayüz tasarımı ve uygulaması | Faz 5 (temalar), Faz 3 (panel görünümü) | Önerildi |
| Tasarım | **Design** | Anthropic | Tasarım sistemi, erişilebilirlik denetimi, tasarım eleştirisi, UX metinleri | Tema tasarım sistemi, WCAG kontrolü, buton/hata mesajı metinleri | Önerildi |

## Değerlendirilecek: Laravel Boost

Laravel'in resmi paketi (`laravel/boost`, geliştirme bağımlılığı). Yapay zekâ ajanlarına projeye özel Laravel kuralları ve bir MCP sunucusu (veritabanı şeması, rotalar, loglar, sürüme uygun dokümantasyon araması) sağlar. Laravel 13 iskeleti kurulmasını öneriyor. Onay gelirse Faz 2 başında kurulabilir. **Durum:** Önerildi.

## Zaten mevcut (kurulum gerekmez)

| Komut | Ne işe yarar |
|---|---|
| `/security-review` | Bekleyen değişikliklerin güvenlik incelemesi |
| `/code-review` | Değişikliklerde hata/doğruluk incelemesi |
| `/simplify` | Kod sadeleştirme ve tekrar temizliği |

## Notlar

- **Security Guidance** ve **Claude Security** hook kullanır (her düzenlemede/oturum sonunda otomatik çalışır) — bu yüzden "privileged" erişimlidir. İkisi de Anthropic yayınıdır.
- Topluluk plugin'leri Anthropic dizininde incelenmiştir ama Anthropic tarafından yazılmamıştır.
- Elendi: *php harmony* (Symfony odaklı), *securitymaxxing* / *finecomb* (Anthropic güvenlik plugin'leriyle büyük ölçüde örtüşüyor — istenirse eklenebilir).

## İleride projeye özel skill

Altyapı oturdukça `.claude/skills/` altına projeye özel skill'ler yazılabilir:

- `new-theme` — yeni tema iskeleti oluşturma adımları
- `new-payment-driver` — yeni ödeme sağlayıcı ekleme kontrol listesi
- `new-site` — yeni mağaza kurulumu (env, tema, demo veri)
