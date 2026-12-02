<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Theme\ThemeManager;
use App\Support\Theme\ThemePreview;
use App\Support\Theme\ThemeServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Aktif temayı istek başında uygular (uzun ömürlü süreçlerde/Octane'de de doğru tema). */
class ApplyTheme
{
    public function handle(Request $request, Closure $next): Response
    {
        $themes = resolve(ThemeManager::class);
        $themes->preview(null);
        ThemePreview::apply($request, $themes); // yalnızca önizlemeyi başlatan yönetici (Faz 21.8)
        ThemeServiceProvider::apply();

        $response = $next($request);
        if ($themes->previewing()) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
