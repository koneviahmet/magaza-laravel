<?php

declare(strict_types=1);

namespace App\Settings;

use App\Domain\Shared\Enums\Currency;
use Spatie\LaravelSettings\Settings;

/**
 * Ticari ayarlar: para birimi, KDV, fiyat gösterimi.
 */
class CommerceSettings extends Settings
{
    /** ISO 4217 kodu (TRY, USD...). */
    public string $currency;

    /** Ürün fiyatları KDV dahil mi giriliyor? (Türkiye'de genelde dahil) */
    public bool $prices_include_vat;

    /** Yeni ürünler için varsayılan KDV oranı (%). */
    public int $default_vat_rate;

    /** @var list<int> Seçilebilir KDV oranları (%). */
    public array $vat_rates;

    /** İndirimli ürünlerde "son 30 günün en düşük fiyatı" gösterilsin mi (fiyat etiketi yönetmeliği). */
    public bool $show_lowest_price_30_days;

    /** Stokta olmayan ürünler listelerde gösterilsin mi? */
    public bool $show_out_of_stock;

    /** Misafir olarak satın almaya izin ver. */
    public bool $guest_checkout;

    public static function group(): string
    {
        return 'commerce';
    }

    public function currencyEnum(): Currency
    {
        return Currency::from($this->currency);
    }
}
