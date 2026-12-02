<?php

declare(strict_types=1);

namespace App\Domain\Payment\Data;

final readonly class RefundResult
{
    /**
     * @param  array<string, mixed>  $request  maskelenmiş istek
     * @param  array<string, mixed>  $response  maskelenmiş yanıt
     */
    public function __construct(
        public bool $succeeded,
        public ?string $providerRefundId = null,
        public ?string $error = null,
        public array $request = [],
        public array $response = [],
        public ?int $httpStatus = null,
    ) {}
}
