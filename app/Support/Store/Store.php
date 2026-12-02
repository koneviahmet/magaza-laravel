<?php

declare(strict_types=1);

namespace App\Support\Store;

use App\Domain\Shared\Enums\Currency;
use App\Domain\Shared\ValueObjects\Money;
use App\Settings\CommerceSettings;
use App\Settings\GeneralSettings;
use App\Support\Theme\ThemeManager;

/**
 * Aktif mağazanın (sitenin) tek erişim noktası.
 *
 * Değerler katmanlı okunur: veritabanı ayarları (admin panelden değişir)
 * → config/store.php (.env, kurulum anındaki varsayılan).
 * Uygulamanın geri kalanı ayarlara doğrudan değil, bu sınıf üzerinden erişir;
 * böylece ileride çok kiracılı (multi-tenant) yapıya geçiş tek noktadan yapılır.
 */
final readonly class Store
{
    public function __construct(
        private GeneralSettings $general,
        private CommerceSettings $commerce,
    ) {}

    /** Sitenin kısa kodu (sites/{code} override klasörü, önbellek öneki). */
    public function code(): string
    {
        return (string) config('store.code');
    }

    public function name(): string
    {
        return $this->general->store_name ?: (string) config('app.name');
    }

    public function tagline(): ?string
    {
        return $this->general->tagline;
    }

    public function currency(): Currency
    {
        return Currency::tryFrom($this->commerce->currency)
            ?? Currency::from((string) config('store.currency'));
    }

    /** Mağaza para biriminde tutar oluşturur: store()->money(12990) */
    public function money(int $amount): Money
    {
        return Money::of($amount, $this->currency());
    }

    public function theme(): string
    {
        return resolve(ThemeManager::class)->active()->slug;
    }

    /** @return list<string> */
    public function locales(): array
    {
        $locales = (array) config('store.locales');

        return $locales === [] ? [(string) config('app.locale')] : array_values($locales);
    }

    public function defaultLocale(): string
    {
        return $this->locales()[0];
    }

    public function orderPrefix(): string
    {
        return (string) config('store.order_prefix');
    }

    public function adminPath(): string
    {
        return trim((string) config('store.admin_path'), '/');
    }

    public function pricesIncludeVat(): bool
    {
        return $this->commerce->prices_include_vat;
    }

    public function isInMaintenance(): bool
    {
        return $this->general->maintenance_mode;
    }

    /** Siteye özel dosyaların kökü: sites/{code} */
    public function sitePath(string $path = ''): string
    {
        return base_path('sites/'.$this->code().($path !== '' ? '/'.ltrim($path, '/') : ''));
    }
}
