<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Support\Theme\ThemePreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Canlı önizleme girişi/çıkışı (Faz 21.8). Bağlantı imzalı ve süreli; yalnızca başlatan yönetici oturumu. */
class ThemePreviewController extends Controller
{
    public function enter(Request $request, string $token): RedirectResponse
    {
        abort_unless(ThemePreview::enter($request, $token), 403, 'Önizleme yalnızca başlatan yönetici oturumunda açılır.');

        return redirect('/');
    }

    public function leave(Request $request): RedirectResponse
    {
        ThemePreview::leave($request);

        return redirect('/');
    }
}
