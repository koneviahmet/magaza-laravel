<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class OrderSettings extends Settings
{
    public bool $customer_can_cancel;

    public int $return_window_days;

    public bool $returns_enabled;

    /** @phpstan-var array<string, string> — kargo firması kodu => takip URL şablonu ({tracking} yer tutucusu) */
    public array $carrier_tracking_url_templates;

    public static function group(): string
    {
        return 'order';
    }
}
