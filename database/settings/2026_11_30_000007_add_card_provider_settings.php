<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('payment', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('max_installments', 1); // 1 = taksit kapalı
            $blueprint->add('iyzico_sandbox', true);
            $blueprint->addEncrypted('iyzico_api_key');
            $blueprint->addEncrypted('iyzico_secret_key');
            $blueprint->add('iyzico_identity_fallback', '11111111111'); // TCKN alınmadıysa gönderilecek değer (iyzico ile teyit edilmeli)
            $blueprint->add('paytr_test_mode', true);
            $blueprint->add('paytr_merchant_id');
            $blueprint->addEncrypted('paytr_merchant_key');
            $blueprint->addEncrypted('paytr_merchant_salt');
        });
    }
};
