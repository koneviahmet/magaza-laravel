<?php

use App\Providers\AppServiceProvider;
use App\Providers\CatalogServiceProvider;
use App\Providers\ContentServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\NotificationServiceProvider;
use App\Providers\SiteServiceProvider;
use App\Support\Plugins\PluginServiceProvider;
use App\Support\Theme\ThemeServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    CatalogServiceProvider::class,
    ContentServiceProvider::class,
    AdminPanelProvider::class,
    HorizonServiceProvider::class,
    NotificationServiceProvider::class,
    ThemeServiceProvider::class,
    SiteServiceProvider::class,
    PluginServiceProvider::class,
];
