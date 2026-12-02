<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('marketing', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('ga4_measurement_id');
            $blueprint->add('gtm_container_id');
            $blueprint->add('meta_pixel_id');
            $blueprint->add('feed_enabled', false);
            $blueprint->add('feed_token', Str::random(32)); // besleme adresindeki gizli parça
            $blueprint->add('newsletter_enabled', true);
            $blueprint->add('contact_form_enabled', true);
        });

        $this->migrator->add('seo.organization_logo');
    }
};
