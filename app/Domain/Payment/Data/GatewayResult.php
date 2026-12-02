<?php

declare(strict_types=1);

namespace App\Domain\Payment\Data;

/**
 * Sağlayıcıdan gelen, imzası doğrulanmış sonuç. Tutarlar kuruş.
 */
final readonly class GatewayResult
{
    /** @param array<string, mixed> $raw maskelenmiş */
    public function __construct(
        public string $reference,
        public bool $succeeded,
        public ?int $amount,
        public ?int $paidAmount,
        public string $currency,
        public string $idempotencyKey,
        public ?string $providerPaymentId = null,
        public int $installments = 1,
        public ?string $cardLastFour = null,
        public ?string $cardAssociation = null,
        public ?string $failureCode = null,
        public ?string $failureMessage = null,
        public array $raw = [],
        /** Para çekildi ama sağlayıcı incelemesinde (ör. iyzico fraudStatus = 0): onaylama, incelemeye al. */
        public bool $needsReview = false,
    ) {}
}
