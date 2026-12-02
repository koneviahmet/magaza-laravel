<?php

declare(strict_types=1);

namespace App\Support\Security;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cloudflare Turnstile sunucu doğrulaması (resmi doküman, 2026-11-30):
 * POST https://challenges.cloudflare.com/turnstile/v0/siteverify — secret, response (formdaki `cf-turnstile-response`), remoteip.
 * Yanıt: {success, error-codes, hostname, ...}. Belirteç 5 dk geçerli ve tek kullanımlık, en fazla 2048 karakter.
 */
final class Turnstile
{
    public const string URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public const string FIELD = 'cf-turnstile-response';

    public static function enabled(): bool
    {
        return (bool) config('security.turnstile.enabled') && filled(config('security.turnstile.site_key')) && filled(config('security.turnstile.secret_key'));
    }

    public static function verify(?string $token, ?string $ip): bool
    {
        if (! is_string($token) || $token === '' || strlen($token) > 2048) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post(self::URL, array_filter([
                'secret' => (string) config('security.turnstile.secret_key'),
                'response' => $token,
                'remoteip' => $ip,
            ]));
        } catch (Throwable $e) {
            // Cloudflare'e ulaşılamazsa form engellenir (kapalı-güvenli); hız sınırları ayrıca geçerli.
            Log::warning('Turnstile doğrulaması yapılamadı', ['error' => $e->getMessage()]);

            return false;
        }

        return $response->successful() && $response->json('success') === true;
    }
}
