<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Security\ContentSecurityPolicy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * HTTP güvenlik başlıkları + CSP. Nonce istek başında üretilir (Vite, Livewire ve tema stilleri kullanır);
 * HTML yanıtlarına mağaza veya panel CSP'si eklenir.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', (string) config('security.referrer_policy'));
        $headers->set('Permissions-Policy', (string) config('security.permissions_policy'));
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->remove('X-Powered-By');

        if (config('security.hsts.enabled') && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age='.(int) config('security.hsts.max_age').(config('security.hsts.include_subdomains') ? '; includeSubDomains' : ''));
        }

        $type = (string) $headers->get('Content-Type');
        if (config('security.csp.enabled') && ($type === '' || str_contains($type, 'text/html'))) {
            $admin = trim((string) config('store.admin_path'), '/');
            $policy = $request->is($admin, $admin.'/*', 'livewire*', 'horizon*')
                ? ContentSecurityPolicy::admin()
                : ContentSecurityPolicy::storefront($nonce);

            $headers->set(config('security.csp.report_only') ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy', $policy);
        }

        return $response;
    }
}
