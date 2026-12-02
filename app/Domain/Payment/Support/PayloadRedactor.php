<?php

declare(strict_types=1);

namespace App\Domain\Payment\Support;

/** Loglanan sağlayıcı yüklerinden kart, CVV, token, anahtar ve kimlik bilgilerini maskeler. */
final class PayloadRedactor
{
    private const array SENSITIVE = ['card', 'cvv', 'cvc', 'pan', 'expire', 'token', 'secret', 'key', 'password', 'identity', 'tckn', 'hash', 'signature', 'phone', 'gsm'];

    /**
     * @param  array<mixed>  $payload
     * @return array<mixed>
     */
    public static function redact(array $payload): array
    {
        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $payload[$key] = self::redact($value);
            } elseif (is_string($key) && self::isSensitive($key)) {
                $payload[$key] = '***';
            }
        }

        return $payload;
    }

    private static function isSensitive(string $key): bool
    {
        $key = strtolower($key);

        foreach (self::SENSITIVE as $needle) {
            if (str_contains($key, $needle)) {
                return true;
            }
        }

        return false;
    }
}
