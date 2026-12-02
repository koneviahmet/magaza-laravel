<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // code => {subject, intro, outro} — boş alan = varsayılan metin (Faz 19.8)
        $this->migrator->add('notifications.templates', []);
    }
};
