<?php

declare(strict_types=1);

namespace App\Domain\Cart\Exceptions;

use DomainException;

final class CartException extends DomainException
{
    public static function unavailable(): self
    {
        return new self('Bu ürün şu anda satışta değil.');
    }

    public static function outOfStock(int $available): self
    {
        return new self($available > 0 ? "Bu üründen en fazla {$available} adet alabilirsiniz." : 'Bu ürün tükendi.');
    }

    public static function maxPerLine(int $max): self
    {
        return new self("Bir üründen en fazla {$max} adet ekleyebilirsiniz.");
    }

    public static function tooManyLines(int $max): self
    {
        return new self("Sepete en fazla {$max} farklı ürün eklenebilir.");
    }

    public static function notActive(): self
    {
        return new self('Bu sepet artık kullanılamıyor.');
    }
}
