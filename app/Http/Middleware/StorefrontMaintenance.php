<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Settings\GeneralSettings;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Bakım modunda mağaza ziyaretçilere kapanır; panele giriş yapmış yöneticiler görmeye devam eder. */
class StorefrontMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (resolve(GeneralSettings::class)->maintenance_mode) {
            $admin = auth()->user();

            if (! $admin instanceof User || ! $admin->canAccessPanel(Filament::getPanel('admin'))) {
                return response()->view('theme::pages.maintenance', [], 503)->header('Retry-After', '3600');
            }
        }

        return $next($request);
    }
}
