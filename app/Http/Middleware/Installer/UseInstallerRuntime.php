<?php

declare(strict_types=1);

namespace App\Http\Middleware\Installer;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kurulum yollarında (/kurulum*) oturum ve önbellek dosyada: kurulmamış sunucuda Redis/veritabanı henüz yoktur.
 * Global ve en başta çalışır (oturum başlamadan önce).
 */
final class UseInstallerRuntime
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('kurulum', 'kurulum/*')) {
            // Yalnızca henüz var olmayabilecek altyapıya bağlı sürücüler değişir (testlerdeki array sürücüleri korunur).
            $needsInfra = ['redis', 'database', 'memcached', 'dynamodb'];
            config(array_filter([
                'session.driver' => in_array(config('session.driver'), $needsInfra, true) ? 'file' : null,
                'cache.default' => in_array(config('cache.default'), $needsInfra, true) ? 'file' : null,
                'queue.default' => in_array(config('queue.default'), $needsInfra, true) ? 'sync' : null,
            ]));
            config(['session.cookie' => 'store_installer']);
        }

        return $next($request);
    }
}
