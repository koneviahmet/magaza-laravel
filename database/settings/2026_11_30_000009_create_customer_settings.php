<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('customer', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('registration_enabled', true);
            $blueprint->add('deletion_grace_days', 14);       // hesap silme bekleme süresi (hukukçu teyidi — ACIK-KARARLAR)
            $blueprint->add('claim_guest_orders', true);      // doğrulanmış e-postayla eşleşen misafir siparişleri hesaba bağla
        });
    }
};
