<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class SeoSettings extends Settings
{
    /** Sayfa başlığı şablonu: "%s | Mağaza Adı" */
    public string $title_template;

    public ?string $default_meta_description = null;

    public ?string $default_og_image = null;

    /** Arama motorlarının siteyi dizine eklemesine izin ver (geliştirmede kapalı tutulabilir). */
    public bool $allow_indexing;

    public ?string $google_site_verification = null;

    /** Organization yapılandırılmış verisi için logo (storage yolu). */
    public ?string $organization_logo = null;

    public static function group(): string
    {
        return 'seo';
    }
}
