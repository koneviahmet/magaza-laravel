<?php

declare(strict_types=1);

namespace App\Support\Plugins;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Eklenti sistemi (Faz 22). Etkin eklentiler `booting` aşamasında kaydedilir: tüm çekirdek sağlayıcılar kayıtlıdır,
 * hiçbiri henüz boot olmamıştır — eklenti sağlayıcıları normal sırada boot olur; panel (tembel) eklenti sayfalarını görür.
 */
final class PluginServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PluginRepository::class, fn (): PluginRepository => new PluginRepository(
            (string) config('store.plugins_path', base_path('plugins')),
            (string) config('store.plugins_installed_path', storage_path('app/plugins')),
        ));
        $this->app->singleton(PluginManager::class);

        $this->app->booting(fn (Application $app) => $app->make(PluginManager::class)->loadActive($app));
    }
}
