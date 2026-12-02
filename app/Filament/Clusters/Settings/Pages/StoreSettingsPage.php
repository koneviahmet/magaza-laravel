<?php

declare(strict_types=1);

namespace App\Filament\Clusters\Settings\Pages;

use App\Filament\Clusters\Settings\SettingsCluster;
use App\Filament\Support\Admin;
use App\Support\Auth\Permissions;
use Filament\Pages\SettingsPage;

/** Tüm ayar sayfalarının ortak tabanı: küme ve yetki. */
abstract class StoreSettingsPage extends SettingsPage
{
    protected static ?string $cluster = SettingsCluster::class;

    public static function canAccess(): bool
    {
        return (bool) Admin::user()?->can(Permissions::ManageSettings->value);
    }
}
