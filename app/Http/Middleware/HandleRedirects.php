<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Content\Models\MenuItem;
use App\Domain\Content\Models\Redirect;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Yalnızca sayfa bulunamadığında (404) yönlendirme tablosuna bakar; normal isteklere maliyeti yoktur.
 * 301/302 → hedef (yalnızca site içi yol veya https), 410 → "kalıcı olarak kaldırıldı".
 */
class HandleRedirects
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() !== 404 || ! $request->isMethod('GET') || $request->expectsJson()) {
            return $response;
        }

        $admin = trim((string) config('store.admin_path'), '/');
        if ($request->is($admin, $admin.'/*', 'livewire*', 'kurulum', 'kurulum/*')) {
            return $response;
        }

        $redirect = Redirect::query()->where('source_path', Redirect::normalize($request->getPathInfo()))->where('is_active', true)->first();
        if (! $redirect instanceof Redirect) {
            return $response;
        }

        Redirect::query()->whereKey($redirect->id)->update(['hits' => \DB::raw('hits + 1'), 'last_hit_at' => now()]);

        if ($redirect->status_code === 410) {
            // Genel ara katmanda çalışır: oturum hata çantası paylaşılmamış olabilir.
            return response()->view('theme::errors.404', ['gone' => true, 'errors' => new ViewErrorBag], 410);
        }

        $target = MenuItem::safeUrl($redirect->target);
        if ($target === null) {
            return $response;
        }

        $query = $request->getQueryString();

        return redirect()->to($target.($query && ! str_contains($target, '?') ? '?'.$query : ''), in_array($redirect->status_code, [301, 302], true) ? $redirect->status_code : 301);
    }
}
