<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('payment', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('enabled_methods', ['card', 'bank_transfer', 'cash_on_delivery']);
            $blueprint->add('card_gateway', 'fake'); // iyzico | paytr (doğrulanınca) | fake (yalnızca yerel/test)
            $blueprint->add('bank_transfer_hold_hours', 48);
            $blueprint->add('cod_fee', 2990); // kuruş, KDV dahil
            $blueprint->add('cod_fee_vat_rate', 20);
            $blueprint->add('cod_min_order_amount', 0);
            $blueprint->add('cod_max_order_amount', 1000000); // 10.000 ₺ üzeri kapıda ödeme yok
        });
    }
};
