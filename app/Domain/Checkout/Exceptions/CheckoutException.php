<?php

declare(strict_types=1);

namespace App\Domain\Checkout\Exceptions;

use DomainException;

final class CheckoutException extends DomainException
{
    public static function emptyCart(): self
    {
        return new self('Sepetiniz boş.');
    }

    public static function cartHasProblems(): self
    {
        return new self('Sepetinizde stokta olmayan veya satıştan kalkan ürünler var. Lütfen sepetinizi kontrol edin.');
    }

    public static function promotionUnavailable(): self
    {
        return new self('Kullandığınız kupon veya kampanya artık geçerli değil (kullanım sınırı dolmuş olabilir). Kuponu sepetten kaldırıp tekrar deneyin.');
    }

    public static function quoteChanged(): self
    {
        return new self('Siz sayfadayken fiyat, stok veya kargo bilgisi değişti. Lütfen güncel toplamı kontrol edip tekrar onaylayın.');
    }

    public static function expired(): self
    {
        return new self('Ödeme oturumunun süresi doldu. Lütfen tekrar deneyin.');
    }

    public static function shippingUnavailable(): self
    {
        return new self('Seçtiğiniz kargo yöntemi bu adres için kullanılamıyor.');
    }

    public static function minimumOrder(string $amount): self
    {
        return new self("En az {$amount} tutarında sipariş verebilirsiniz.");
    }

    public static function guestCheckoutDisabled(): self
    {
        return new self('Sipariş vermek için giriş yapmalısınız.');
    }

    public static function paymentUnavailable(): self
    {
        return new self('Seçtiğiniz ödeme yöntemi bu sipariş için kullanılamıyor.');
    }

    public static function insufficientStock(string $name): self
    {
        return new self("\"{$name}\" için yeterli stok kalmadı. Sepetiniz güncellendi.");
    }
}
