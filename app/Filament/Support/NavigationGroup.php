<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Support\Contracts\HasLabel;

/**
 * Panel menü grupları — sıra burada belirlenir. Sonraki fazlar kaynaklarını bu gruplara ekler.
 */
enum NavigationGroup: string implements HasLabel
{
    case Catalog = 'catalog';
    case Sales = 'sales';
    case Customers = 'customers';
    case Content = 'content';
    case Marketing = 'marketing';
    case Plugins = 'plugins';
    case Settings = 'settings';
    case System = 'system';

    public function getLabel(): string
    {
        return match ($this) {
            self::Catalog => __('admin.nav.catalog'),
            self::Sales => __('admin.nav.sales'),
            self::Customers => __('admin.nav.customers'),
            self::Content => __('admin.nav.content'),
            self::Marketing => __('admin.nav.marketing'),
            self::Plugins => __('admin.nav.plugins'),
            self::Settings => __('admin.nav.settings'),
            self::System => __('admin.nav.system'),
        };
    }
}
