<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class CatalogSettings extends Settings
{
    public int $low_stock_threshold;

    public int $new_badge_days;

    public int $products_per_page;

    public bool $reviews_enabled;

    public bool $reviews_require_approval;

    public int $max_variant_combinations;

    public static function group(): string
    {
        return 'catalog';
    }
}
