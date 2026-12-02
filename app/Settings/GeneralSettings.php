<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Mağazanın genel bilgileri. Yönetim panelinden (Faz 3) düzenlenir.
 */
class GeneralSettings extends Settings
{
    public string $store_name;

    public ?string $tagline = null;

    public ?string $logo_path = null;

    public ?string $favicon_path = null;

    public ?string $email = null;

    public ?string $phone = null;

    public ?string $whatsapp = null;

    public ?string $address = null;

    /** @var array<string, string> platform => url (instagram, facebook, x, youtube, tiktok) */
    public array $social_links;

    /** Bakım modunda yalnızca yöneticiler siteyi görür. */
    public bool $maintenance_mode;

    public static function group(): string
    {
        return 'general';
    }
}
