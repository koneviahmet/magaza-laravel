<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class PaymentSettings extends Settings
{
    /** @phpstan-var list<string> — card | bank_transfer | cash_on_delivery alt kümesi */
    public array $enabled_methods;

    /** iyzico | paytr | fake (fake yalnızca yerel/test) */
    public string $card_gateway;

    public int $bank_transfer_hold_hours;

    /** Kuruş, KDV dahil */
    public int $cod_fee;

    public int $cod_fee_vat_rate;

    public int $cod_min_order_amount;

    public int $cod_max_order_amount;

    /** 1 = taksit kapalı */
    public int $max_installments;

    public bool $iyzico_sandbox;

    public ?string $iyzico_api_key;

    public ?string $iyzico_secret_key;

    /** Müşteriden TCKN alınmadığında iyzico'ya gönderilecek kimlik no (iyzico ile teyit edilmeli). */
    public string $iyzico_identity_fallback;

    public bool $paytr_test_mode;

    public ?string $paytr_merchant_id;

    public ?string $paytr_merchant_key;

    public ?string $paytr_merchant_salt;

    /** Veritabanında şifreli saklanan anahtarlar. */
    /** @return list<string> */
    public static function encrypted(): array
    {
        return ['iyzico_api_key', 'iyzico_secret_key', 'paytr_merchant_key', 'paytr_merchant_salt'];
    }

    public function iyzicoConfigured(): bool
    {
        return filled($this->iyzico_api_key) && filled($this->iyzico_secret_key);
    }

    public function paytrConfigured(): bool
    {
        return filled($this->paytr_merchant_id) && filled($this->paytr_merchant_key) && filled($this->paytr_merchant_salt);
    }

    public static function group(): string
    {
        return 'payment';
    }
}
