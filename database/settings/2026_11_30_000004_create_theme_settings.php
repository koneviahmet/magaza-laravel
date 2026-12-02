<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('theme', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('active');
            $blueprint->add('values', []);
            $blueprint->add('layouts', []);
            $blueprint->add('revision', 1);
        });
    }
};
