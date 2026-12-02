<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Security\Turnstile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Herkese açık formlarda bot koruması (POST). Turnstile anahtarları girilmemişse devre dışıdır. */
class VerifyTurnstile
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && Turnstile::enabled()
            && ! Turnstile::verify((string) $request->input(Turnstile::FIELD), $request->ip())) {
            return back()->withInput($request->except(['password', 'password_confirmation', Turnstile::FIELD]))
                ->withErrors(['turnstile' => __('Güvenlik doğrulaması tamamlanamadı. Lütfen tekrar deneyin.')]);
        }

        return $next($request);
    }
}
