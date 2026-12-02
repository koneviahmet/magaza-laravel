<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('order', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('customer_can_cancel', true);  // ödeme bekleyen / onaylı (henüz hazırlanmamış) siparişte
            $blueprint->add('return_window_days', 14);     // cayma süresi (mevzuattan teyit edilmeli)
            $blueprint->add('returns_enabled', true);
            $blueprint->add('carrier_tracking_url_templates', []); // {"yurtici": "https://...{tracking}..."} — panelden, firmadan teyitli
        });
    }
};
