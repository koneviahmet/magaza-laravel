<?php

declare(strict_types=1);

namespace App\Domain\Payment\Contracts;

use App\Domain\Payment\Data\RefundResult;
use App\Domain\Payment\Models\Payment;
use App\Domain\Shared\ValueObjects\Money;

/**
 * Sağlayıcı üzerinden para iadesi yapabilen sürücüler (19.11). Sürücü DURUM DEĞİŞTİRMEZ;
 * yalnızca sağlayıcıyla konuşur. Kayıt ve tutar denetimi RefundPaymentAction'da.
 */
interface RefundsPayments
{
    /** $reference: bu iade için tekil, harf/rakam (≤ 64) — sağlayıcıya iz/idempotency olarak gönderilir. */
    public function refund(Payment $payment, Money $amount, string $reference): RefundResult;
}
