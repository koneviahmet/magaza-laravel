<?php

declare(strict_types=1);

namespace App\Support\Security;

use App\Support\Consent;
use Illuminate\Support\Facades\Vite;

/**
 * Mağaza CSP'si: betikler yalnızca kendi alan adımız + istek başına nonce. Alpine (Livewire ile gelen standart sürüm)
 * ifadeleri değerlendirdiği için 'unsafe-eval' gereklidir (CSP-uyumlu Alpine sürümü: ACIK-KARARLAR).
 * Ölçüm/reklam alan adları yalnızca ziyaretçi onay verdiyse eklenir; Turnstile ve ödeme iFrame'i yalnızca gerekirse.
 */
final class ContentSecurityPolicy
{
    private const array TURNSTILE = ['https://challenges.cloudflare.com'];

    private const array PAYTR = ['https://www.paytr.com'];

    private const array ANALYTICS_SCRIPT = ['https://www.googletagmanager.com'];

    private const array ANALYTICS_CONNECT = ['https://*.google-analytics.com', 'https://*.analytics.google.com', 'https://www.googletagmanager.com'];

    private const array ANALYTICS_IMG = ['https://*.google-analytics.com', 'https://www.googletagmanager.com'];

    private const array MARKETING_SCRIPT = ['https://connect.facebook.net'];

    private const array MARKETING_CONNECT = ['https://www.facebook.com', 'https://connect.facebook.net'];

    private const array MARKETING_IMG = ['https://www.facebook.com'];

    public static function storefront(string $nonce): string
    {
        $consent = Consent::current();
        $turnstile = (bool) config('security.turnstile.enabled');

        $script = ["'self'", "'nonce-{$nonce}'", "'unsafe-eval'", ...self::PAYTR];
        $connect = ["'self'"];
        $img = ["'self'", 'data:', 'blob:', ...self::mediaOrigin()];
        // Video bloğu (Faz 21.6): yalnızca çerezsiz YouTube ve Vimeo, tıklayınca yüklenir.
        $frame = ["'self'", ...self::PAYTR, 'https://www.youtube-nocookie.com', 'https://player.vimeo.com'];

        if ($turnstile) {
            $script = [...$script, ...self::TURNSTILE];
            $frame = [...$frame, ...self::TURNSTILE];
        }
        if ($consent['analytics']) {
            $script = [...$script, ...self::ANALYTICS_SCRIPT];
            $connect = [...$connect, ...self::ANALYTICS_CONNECT];
            $img = [...$img, ...self::ANALYTICS_IMG];
        }
        if ($consent['marketing']) {
            $script = [...$script, ...self::MARKETING_SCRIPT];
            $connect = [...$connect, ...self::MARKETING_CONNECT];
            $img = [...$img, ...self::MARKETING_IMG];
        }

        // Geliştirmede Vite sunucusu (npm run dev).
        if (Vite::isRunningHot()) {
            $hot = trim((string) @file_get_contents(public_path('hot')));
            $ws = preg_replace('#^http#', 'ws', $hot);
            $script[] = $hot;
            $connect = [...$connect, $hot, (string) $ws];
        }

        $directives = [
            'default-src' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
            'frame-ancestors' => ["'self'"],
            'form-action' => ["'self'"],
            'script-src' => $script,
            'style-src' => ["'self'", "'nonce-{$nonce}'", ...(Vite::isRunningHot() ? ["'unsafe-inline'"] : [])],
            'style-src-attr' => ["'unsafe-inline'"],
            'img-src' => $img,
            'font-src' => ["'self'", 'data:'],
            'connect-src' => $connect,
            'frame-src' => $frame,
            'manifest-src' => ["'self'"],
        ];

        if (app()->isProduction()) {
            $directives['upgrade-insecure-requests'] = [];
        }
        if (config('security.csp.report')) {
            $directives['report-uri'] = [route('csp.report', absolute: false)];
        }

        return self::compile($directives);
    }

    /**
     * Medya uzak diskte (S3/R2 + CDN) ise görsellerin geldiği köken.
     *
     * @return list<string>
     */
    private static function mediaOrigin(): array
    {
        $disk = (string) config('media-library.disk_name');
        if ($disk === 'public' || $disk === '') {
            return [];
        }

        $parts = parse_url((string) config("filesystems.disks.{$disk}.url"));

        return isset($parts['scheme'], $parts['host']) ? [$parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '')] : [];
    }

    /** Yönetim paneli (Filament satır içi betik/stil kullanır): yalnızca çerçeveleme, eklenti ve form hedefi sınırları. */
    public static function admin(): string
    {
        return self::compile([
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
            'frame-ancestors' => ["'self'"],
            'form-action' => ["'self'"],
        ]);
    }

    /** @param array<string, list<string>> $directives */
    private static function compile(array $directives): string
    {
        return implode('; ', array_map(
            fn (string $name, array $values): string => trim($name.' '.implode(' ', array_unique($values))),
            array_keys($directives), $directives,
        ));
    }
}
