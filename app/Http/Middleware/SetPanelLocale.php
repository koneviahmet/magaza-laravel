<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Settings\AdminSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Panel arayüz dilini kullanıcının tercihine göre ayarlar. */
class SetPanelLocale
{
    public const array SUPPORTED = ['tr', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $locale = $user instanceof User ? $user->locale : resolve(AdminSettings::class)->default_locale;

        app()->setLocale(in_array($locale, self::SUPPORTED, true) ? $locale : 'tr');

        return $next($request);
    }
}
