<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('notifications', function (SettingsBlueprint $blueprint): void {
            // Kapatılabilir müşteri bildirimleri (işlemsel; güvenlik e-postaları kapatılamaz).
            $blueprint->add('disabled_codes', []);
            $blueprint->add('mail_footer');
            // SMS: null (kapalı) | log (yalnızca kayıt) | netgsm
            $blueprint->add('sms_driver', 'null');
            $blueprint->add('sms_header');           // BTK/İYS onaylı gönderici adı
            $blueprint->add('sms_codes', ['order.shipped']); // SMS ile de gidecek bildirimler
            $blueprint->addEncrypted('netgsm_username');
            $blueprint->addEncrypted('netgsm_password');
            // Terk edilmiş sepet: yalnızca ticari ileti izni olanlara (K-063).
            $blueprint->add('abandoned_cart_enabled', false);
            $blueprint->add('abandoned_cart_delay_hours', 3);
            $blueprint->add('admin_new_order_mail', true);
        });
    }
};
