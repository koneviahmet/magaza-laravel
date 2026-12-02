<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Events;

use App\Domain\Catalog\Models\Product;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class ProductPriceChanged
{
    use Dispatchable;

    public function __construct(public Product $product) {}
}
