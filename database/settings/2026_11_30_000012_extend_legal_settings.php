<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('legal.trade_registry_number');
        $this->migrator->add('legal.etbis_number');
        $this->migrator->add('legal.kvkk_contact_email');
        $this->migrator->add('legal.show_seller_info_in_footer', true);
        // Saklama süreleri (gün) — hukukçu ile kesinleştirilecek (ACIK-KARARLAR).
        $this->migrator->add('legal.retention_contact_messages_days', 730);
        $this->migrator->add('legal.retention_abandoned_carts_days', 90);
        $this->migrator->add('legal.retention_checkout_sessions_days', 30);
        $this->migrator->add('legal.dsr_response_days', 30);
    }
};
