<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('install', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('installed_at');   // store:install tamamlandığında
            $blueprint->add('core_version');   // son store:install / store:update sürümü
            $blueprint->add('updated_at');
        });
    }
};
