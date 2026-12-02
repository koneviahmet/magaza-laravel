<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Müşteriye giden e-postaların gönderen bilgileri ve yönetici bildirim adresleri.
 * SMTP bilgileri .env'de kalır (gizli anahtar).
 */
class MailSettings extends Settings
{
    public string $from_name;

    public ?string $from_address = null;

    /** @var list<string> Yeni sipariş, düşük stok vb. bildirimlerinin gideceği adresler. */
    public array $admin_notification_emails;

    public static function group(): string
    {
        return 'mail';
    }
}
