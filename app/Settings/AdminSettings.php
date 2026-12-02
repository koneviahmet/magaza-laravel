<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/** Yönetim paneli görünümü. */
class AdminSettings extends Settings
{
    /** Panelin ana rengi (hex). */
    public string $primary_color;

    /** Yeni yöneticilerin varsayılan panel dili. */
    public string $default_locale;

    public static function group(): string
    {
        return 'admin';
    }
}
