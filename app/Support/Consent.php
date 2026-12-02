<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\Legal\Actions\LegalDocumentActions;
use App\Domain\Legal\Enums\LegalDocumentType;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * Çerez onayı. `cookie_consent` çerezi: {"v": politika sürümü, "a": analitik, "m": pazarlama, "id": anonim kimlik}.
 * Çerez yoksa, bozuksa veya çerez politikasının yeni sürümü yayınlandıysa her şey KAPALI kabul edilir ve bant yeniden gösterilir.
 * Zorunlu çerezler (oturum, CSRF, sepet, bu tercih) onaydan bağımsızdır.
 */
final class Consent
{
    public const string COOKIE = 'cookie_consent';

    public const int DAYS = 180; // hukukçu teyidine bağlı (ACIK-KARARLAR)

    /** @return array{analytics: bool, marketing: bool, decided: bool, id: string|null} */
    public static function current(): array
    {
        $raw = request()->cookie(self::COOKIE);
        $data = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($data) || (int) ($data['v'] ?? 0) !== self::policyVersion()) {
            return ['analytics' => false, 'marketing' => false, 'decided' => false, 'id' => null];
        }

        return [
            'analytics' => ($data['a'] ?? $data['analytics'] ?? false) === true,
            'marketing' => ($data['m'] ?? $data['marketing'] ?? false) === true,
            'decided' => true,
            'id' => is_string($data['id'] ?? null) ? $data['id'] : null,
        ];
    }

    public static function policyVersion(): int
    {
        try {
            return LegalDocumentActions::current(LegalDocumentType::CookiePolicy)->version ?? 0;
        } catch (\Throwable) {
            return 0;
        }
    }

    public static function make(bool $analytics, bool $marketing, ?string $id = null): SymfonyCookie
    {
        $value = json_encode(['v' => self::policyVersion(), 'a' => $analytics, 'm' => $marketing, 'id' => $id ?? (string) Str::uuid()], JSON_THROW_ON_ERROR);

        return Cookie::make(self::COOKIE, $value, self::DAYS * 24 * 60, '/', null, request()->isSecure() || app()->isProduction(), false, false, 'lax');
    }
}
