<?php

declare(strict_types=1);

namespace App\Domain\Shared\Exceptions;

use App\Domain\Shared\Enums\Currency;
use InvalidArgumentException;

final class CurrencyMismatchException extends InvalidArgumentException
{
    public static function between(Currency $a, Currency $b): self
    {
        return new self("Farklı para birimleri birlikte hesaplanamaz: {$a->value} ve {$b->value}.");
    }
}
