<?php

declare(strict_types=1);

namespace App\Http\Middleware\Installer;

use App\Support\Install\InstallState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web kurulum sihirbazı kapısı (K-087): kurulu sitede ya da belirteç tanımlı değilken 404.
 * Belirteçle doğrulanmamış oturum yalnızca karşılama sayfasını görür. Kurulum bitince yalnızca "tamamlandı"
 * sayfası, kurulumu yapan oturuma bir kez açıktır.
 */
final class InstallerGate
{
    private const array PUBLIC = ['installer.welcome', 'installer.token'];

    public function handle(Request $request, Closure $next): Response
    {
        $route = (string) $request->route()?->getName();

        if (InstallState::isInstalled()) {
            $finishing = in_array($route, ['installer.done', 'installer.config'], true) && $request->session()->get('installer.finished') === true;
            abort_unless($finishing, 404);

            return $next($request);
        }

        abort_unless(InstallState::hasToken(), 404);

        if (! in_array($route, self::PUBLIC, true) && $request->session()->get('installer.authorized') !== true) {
            return to_route('installer.welcome');
        }

        return $next($request);
    }
}
