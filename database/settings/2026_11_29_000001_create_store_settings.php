<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('general', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('store_name', config('app.name'));
            $blueprint->add('tagline');
            $blueprint->add('logo_path');
            $blueprint->add('favicon_path');
            $blueprint->add('email');
            $blueprint->add('phone');
            $blueprint->add('whatsapp');
            $blueprint->add('address');
            $blueprint->add('social_links', []);
            $blueprint->add('maintenance_mode', false);
        });

        $this->migrator->inGroup('commerce', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('currency', config('store.currency'));
            $blueprint->add('prices_include_vat', true);
            $blueprint->add('default_vat_rate', 20);
            $blueprint->add('vat_rates', [0, 1, 10, 20]);
            $blueprint->add('show_lowest_price_30_days', true);
            $blueprint->add('show_out_of_stock', true);
            $blueprint->add('guest_checkout', true);
        });

        $this->migrator->inGroup('seo', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('title_template', '%s | '.config('app.name'));
            $blueprint->add('default_meta_description');
            $blueprint->add('default_og_image');
            $blueprint->add('allow_indexing', false);
            $blueprint->add('google_site_verification');
        });

        $this->migrator->inGroup('mail', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('from_name', config('app.name'));
            $blueprint->add('from_address');
            $blueprint->add('admin_notification_emails', []);
        });
    }
};
