<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('plugins.active', []);
        $this->migrator->add('plugins.values', []);
        $this->migrator->add('plugins.failed', []);
    }
};
