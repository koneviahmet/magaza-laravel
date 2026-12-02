<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Support\Theme\Theme;
use App\Support\Theme\ThemeRepository;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Kurulu (zip) temaların derlenmiş varlıkları (Faz 21.9). Yalnızca tema klasörü içinde, beyaz listedeki türler;
 * içerik özetli adresle 1 yıl önbellek. Çekirdek temalar Vite derlemesini kullanır (bu uç onlara hizmet etmez).
 */
class ThemeAssetController extends Controller
{
    private const array TYPES = ['css' => 'text/css', 'js' => 'text/javascript', 'woff2' => 'font/woff2', 'woff' => 'font/woff', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];

    public function __invoke(ThemeRepository $themes, string $theme, string $path): BinaryFileResponse
    {
        $t = $themes->find($theme);
        abort_unless($t instanceof Theme && $t->installed, 404);

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $root = realpath($t->path);
        $file = realpath($t->path.'/'.$path);
        abort_unless(isset(self::TYPES[$ext]) && $root !== false && $file !== false && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file), 404);

        return response()->file($file, [
            'Content-Type' => self::TYPES[$ext],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
