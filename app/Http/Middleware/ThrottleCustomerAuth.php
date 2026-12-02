<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Settings\CustomerSettings;
use App\Support\Security\Turnstile;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fortify'ın kendi sınırlayıcısı olmayan müşteri formları için istek sınırı (kayıt, şifre sıfırlama, doğrulama e-postası)
 * ve kayıt kapalıysa kayıt rotalarının kapatılması.
 */
class ThrottleCustomerAuth
{
    /** @var array<string, array{int, int}> rota => [deneme, saniye] */
    private const array LIMITS = [
        'register.store' => [5, 3600],
        'password.email' => [5, 900],
        'password.update' => [10, 900],
        'verification.send' => [3, 600],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $name = (string) $request->route()?->getName();

        if (in_array($name, ['register', 'register.store'], true) && ! resolve(CustomerSettings::class)->registration_enabled) {
            abort(404);
        }

        if ($request->isMethod('POST') && isset(self::LIMITS[$name])) {
            [$max, $decay] = self::LIMITS[$name];
            $key = "customer-auth:{$name}:".$request->ip();

            if (RateLimiter::tooManyAttempts($key, $max)) {
                abort(429);
            }
            RateLimiter::hit($key, $decay);
        }

        // Bot koruması: kayıt ve şifre sıfırlama isteği.
        if ($request->isMethod('POST') && in_array($name, ['register.store', 'password.email'], true)
            && Turnstile::enabled() && ! Turnstile::verify((string) $request->input(Turnstile::FIELD), $request->ip())) {
            return back()->withInput($request->except(['password', 'password_confirmation']))
                ->withErrors(['turnstile' => __('Güvenlik doğrulaması tamamlanamadı. Lütfen tekrar deneyin.')]);
        }

        return $next($request);
    }
}
