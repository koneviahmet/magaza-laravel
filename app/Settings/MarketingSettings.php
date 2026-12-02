<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class MarketingSettings extends Settings
{
    /** G-XXXXXXX */
    public ?string $ga4_measurement_id = null;

    /** GTM-XXXXXX */
    public ?string $gtm_container_id = null;

    public ?string $meta_pixel_id = null;

    public bool $feed_enabled;

    public string $feed_token;

    public bool $newsletter_enabled;

    public bool $contact_form_enabled;

    public static function group(): string
    {
        return 'marketing';
    }
}
