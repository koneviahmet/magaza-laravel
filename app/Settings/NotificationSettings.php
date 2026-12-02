<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class NotificationSettings extends Settings
{
    /** @var list<string> Müşteriye gönderilmeyecek (kapatılmış) bildirim kodları. */
    public array $disabled_codes;

    public ?string $mail_footer = null;

    /** null | log | netgsm */
    public string $sms_driver;

    public ?string $sms_header = null;

    /** @var list<string> */
    public array $sms_codes;

    public ?string $netgsm_username = null;

    public ?string $netgsm_password = null;

    public bool $abandoned_cart_enabled;

    public int $abandoned_cart_delay_hours;

    public bool $admin_new_order_mail;

    /** @phpstan-var array<string, array{subject?: string|null, intro?: string|null, outro?: string|null}> */
    public array $templates = [];

    public static function group(): string
    {
        return 'notifications';
    }

    /** @return list<string> */
    public static function encrypted(): array
    {
        return ['netgsm_username', 'netgsm_password'];
    }

    public function enabled(string $code): bool
    {
        return ! in_array($code, $this->disabled_codes, true);
    }
}
