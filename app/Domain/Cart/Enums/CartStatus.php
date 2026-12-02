<?php

declare(strict_types=1);

namespace App\Domain\Cart\Enums;

enum CartStatus: string
{
    case Active = 'active';
    case Merged = 'merged';
    case Converted = 'converted';
    case Abandoned = 'abandoned';
}
