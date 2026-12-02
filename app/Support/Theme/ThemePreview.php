<?php

declare(strict_types=1);

namespace App\Support\Theme;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Canlı önizleme (Faz 21.8): kaydedilmemiş tema ayarları ve başka bir tema, YALNIZCA önizlemeyi başlatan yöneticiye gösterilir.
 *
 * Akış: panel taslağı önbelleğe yazar (1 saat) → imzalı, süreli bağlantı → mağaza bağlantıyı doğrular, taslağı yöneticinin
 * oturumuna bağlar → aynı oturumdaki sonraki sayfalar da önizlemede kalır ("önizlemeden çık" ile biter). Ziyaretçiler etkilenmez.
 */
final class ThemePreview
{
    private const string SESSION = 'theme_preview';

    /** @param array<string, mixed> $values temizlenmiş ayar değerleri */
    public static function start(User $user, string $theme, array $values): string
    {
        $token = Str::random(40);
        Cache::put("theme-preview:{$token}", ['user' => $user->id, 'theme' => $theme, 'values' => $values], now()->addHour());

        return URL::temporarySignedRoute('store.theme.preview', now()->addHour(), ['token' => $token]);
    }

    /** Mağaza isteğinde: oturumdaki önizlemeyi uygular. Yalnızca önizlemeyi başlatan ve hâlâ oturumu açık yönetici. */
    public static function apply(Request $request, ThemeManager $themes): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $token = $request->session()->get(self::SESSION);
        if (! is_string($token)) {
            return;
        }

        $draft = Cache::get("theme-preview:{$token}");
        $user = auth('web')->user();
        if (! is_array($draft) || ! $user instanceof User || (int) $user->id !== (int) ($draft['user'] ?? 0) || ! $themes->repository()->find((string) $draft['theme']) instanceof Theme) {
            $request->session()->forget(self::SESSION);

            return;
        }

        $themes->activate((string) $draft['theme']);
        $themes->preview((array) $draft['values']);
    }

    public static function enter(Request $request, string $token): bool
    {
        $draft = Cache::get("theme-preview:{$token}");
        $user = auth('web')->user();
        if (! is_array($draft) || ! $user instanceof User || (int) $user->id !== (int) ($draft['user'] ?? 0)) {
            return false;
        }

        $request->session()->put(self::SESSION, $token);

        return true;
    }

    public static function leave(Request $request): void
    {
        $request->session()->forget(self::SESSION);
    }
}
