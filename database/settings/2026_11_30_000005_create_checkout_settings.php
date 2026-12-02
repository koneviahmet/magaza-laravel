<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('checkout', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('require_phone', true);
            $blueprint->add('collect_identity_number', 'optional'); // off | optional | required
            $blueprint->add('gift_wrap_enabled', true);
            $blueprint->add('gift_wrap_fee', 4900); // kuruş, KDV dahil
            $blueprint->add('gift_wrap_vat_rate', 20);
            $blueprint->add('order_note_enabled', true);
            $blueprint->add('max_quantity_per_line', 20);
            $blueprint->add('max_lines_per_cart', 50);
            $blueprint->add('reservation_minutes', 30);
            $blueprint->add('min_order_amount', 0);
        });

        $this->migrator->inGroup('legal', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('company_title');
            $blueprint->add('mersis_number');
            $blueprint->add('tax_office');
            $blueprint->add('tax_number');
            $blueprint->add('kep_address');
            $blueprint->add('address');
        });
    }
};
