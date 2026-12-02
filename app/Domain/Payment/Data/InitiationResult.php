<?php

declare(strict_types=1);

namespace App\Domain\Payment\Data;

/** Ödeme başlatma sonucu: müşteriyi yönlendir, ya da çevrim dışı talimat göster. */
final readonly class InitiationResult
{
    /** @param array<string, mixed> $meta */
    private function __construct(
        public string $type,
        public ?string $redirectUrl = null,
        public ?string $providerToken = null,
        public array $meta = [],
    ) {}

    public static function redirect(string $url, ?string $token = null): self
    {
        return new self('redirect', $url, $token);
    }

    public static function offline(): self
    {
        return new self('offline');
    }
}
