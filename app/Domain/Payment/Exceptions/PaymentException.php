<?php

declare(strict_types=1);

namespace App\Domain\Payment\Exceptions;

use DomainException;

final class PaymentException extends DomainException
{
    public static function alreadyCompleted(): self
    {
        return new self('Bu siparişin ödemesi zaten alınmış.');
    }

    public static function orderNotPayable(): self
    {
        return new self('Bu sipariş için ödeme yapılamaz (iptal edilmiş veya süresi dolmuş).');
    }

    public static function invalidSignature(): self
    {
        return new self('Ödeme bildirimi doğrulanamadı.');
    }

    public static function methodUnavailable(): self
    {
        return new self('Seçtiğiniz ödeme yöntemi bu sipariş için kullanılamıyor.');
    }

    public static function amountMismatch(): self
    {
        return new self('Ödenen tutar sipariş tutarıyla eşleşmiyor; ödeme incelemeye alındı.');
    }

    public static function gatewayNotConfigured(string $code): self
    {
        return new self("\"{$code}\" ödeme sağlayıcısı henüz yapılandırılmadı.");
    }
}
