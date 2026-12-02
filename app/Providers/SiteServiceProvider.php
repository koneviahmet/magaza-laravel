<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Store\Store;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Siteye özel genişletme noktası.
 *
 * sites/{STORE_CODE}/ klasörü varsa:
 *  - bootstrap.php  → çekirdeği değiştirmeden siteye özel kod (event dinleyici, makro, servis bağlama)
 *  - lang/*.json     → siteye özel çeviri ezmeleri
 * Görünüm ezmeleri (sites/{code}/views) Faz 5'te tema yöneticisine bağlanacak.
 */
class SiteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $code = (string) config('store.code');
        $root = base_path("sites/{$code}");

        if ($code === '' || ! is_dir($root)) {
            return;
        }

        if (is_dir("{$root}/lang")) {
            resolve('translator')->addJsonPath("{$root}/lang");
        }

        if (is_file("{$root}/bootstrap.php")) {
            (static function (string $file, Store $store, Application $app): void {
                require $file;
            })("{$root}/bootstrap.php", $this->app->make(Store::class), $this->app);
        }
    }
}
