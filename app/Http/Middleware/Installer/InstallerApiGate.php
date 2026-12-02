<?php

declare(strict_types=1);

namespace App\Http\Middleware\Installer;

use App\Support\Install\InstallState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Kurulum API'si: yalnızca kurulmamış sitede ve geçerli `Authorization: Bearer <belirteç>` ile; aksi hâlde 404/401. */
final class InstallerApiGate
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(InstallState::isInstalled() || ! InstallState::hasToken(), 404);
        abort_unless(InstallState::verifyToken((string) $request->bearerToken()), 401, 'Geçersiz kurulum belirteci.');

        return $next($request);
    }
}
