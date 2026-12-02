<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('admin', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('primary_color', '#7a4b2a'); // kehribar-kahve
            $blueprint->add('default_locale', 'tr');
        });
    }
};
