<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/** Kurulum ve çekirdek sürüm kaydı (store:install / store:update yazar, store:doctor okur). */
class InstallSettings extends Settings
{
    public ?string $installed_at = null;

    public ?string $core_version = null;

    public ?string $updated_at = null;

    public static function group(): string
    {
        return 'install';
    }
}
