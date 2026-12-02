<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Exceptions;

use DomainException;

final class InsufficientStockException extends DomainException
{
    public static function for(string $sku, int $available, int $requested): self
    {
        return new self("{$sku}: yetersiz stok (mevcut {$available}, istenen {$requested}).");
    }
}
