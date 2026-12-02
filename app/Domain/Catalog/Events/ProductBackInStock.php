<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Events;

use App\Domain\Catalog\Models\ProductVariant;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class ProductBackInStock
{
    use Dispatchable;

    public function __construct(public ProductVariant $variant) {}
}
