<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings;

use App\Filament\Support\Admin;
use App\Filament\Support\NavigationGroup;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Mağaza ayarları. Kargo/ödeme (Faz 6–7) ve tema (Faz 5) sayfaları buraya eklenir. */
class SettingsCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?string $navigationLabel = 'Mağaza ayarları';

    protected static ?string $clusterBreadcrumb = 'Ayarlar';

    protected static ?string $slug = 'ayarlar';

    public static function canAccess(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageSettings->value);
    }
}
