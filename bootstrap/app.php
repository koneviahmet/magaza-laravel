<?php

use App\Http\Middleware\HandleRedirects;
use App\Http\Middleware\Installer\UseInstallerRuntime;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Theme\ThemeServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Ödeme sağlayıcılarının sunucudan/tarayıcıdan POST'ları CSRF token taşımaz; imza ile doğrulanır.

        // Bulunamayan sayfalarda yönlendirme tablosu (eski adresler, slug değişiklikleri).
        $middleware->append(HandleRedirects::class);
        $middleware->validateCsrfTokens(except: ['odeme/donus/*', 'odeme/bildirim/*', 'csp-report']);

        // Güvenlik başlıkları + CSP (nonce) — en dışta, yönlendirme/hata yanıtları dahil tüm yanıtlara (Faz 14).
        $middleware->prepend(SecurityHeaders::class);
        // Kurulum yollarında oturum/önbellek dosyada (Redis/veritabanı henüz yok) — oturum başlamadan önce (Faz 20).
        $middleware->prepend(UseInstallerRuntime::class);
        // Çerez onayı tarayıcıda okunur/yazılır (Faz 13 bandı); şifrelenmez, içinde kişisel veri yoktur.
        $middleware->encryptCookies(except: ['cookie_consent']);

        // Giriş gerektiren sayfalar: yönetim yolu Filament girişine, mağaza müşteri girişine.
        $middleware->redirectGuestsTo(function (Request $request): string {
            $admin = trim((string) config('store.admin_path'), '/');

            return $request->is($admin, $admin.'/*') ? route('filament.admin.auth.login') : route('login');
        });
        // Giriş yapmış müşteri giriş/kayıt sayfasına gelirse hesabına.
        $middleware->redirectUsersTo(function (Request $request): string {
            $admin = trim((string) config('store.admin_path'), '/');

            return $request->is($admin, $admin.'/*') ? url($admin) : route('store.account.dashboard');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Mağaza hata sayfaları aktif temadan (theme::errors.404). Panel ve JSON istekleri Laravel/Filament'te kalır.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            $admin = trim((string) config('store.admin_path'), '/');

            if ($request->expectsJson() || $request->is($admin, $admin.'/*', 'livewire*')) {
                return null;
            }

            $status = $e->getStatusCode();

            try {
                ThemeServiceProvider::apply();

                if (view()->exists("theme::errors.{$status}")) {
                    return response()->view("theme::errors.{$status}", [], $status, $e->getHeaders());
                }
            } catch (Throwable) {
                // Tema render edilemezse Laravel'in varsayılan hata sayfasına düş.
            }

            return null;
        });
    })->create();
