<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsBlueprint;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->inGroup('catalog', function (SettingsBlueprint $blueprint): void {
            $blueprint->add('low_stock_threshold', 3); // tesbihlerde stok genelde düşük / tek parça
            $blueprint->add('new_badge_days', 30);
            $blueprint->add('products_per_page', 24);
            $blueprint->add('reviews_enabled', true);
            $blueprint->add('reviews_require_approval', true);
            $blueprint->add('max_variant_combinations', 100);
        });
    }
};
