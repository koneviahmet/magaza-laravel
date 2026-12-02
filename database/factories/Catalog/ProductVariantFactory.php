<?php

declare(strict_types=1);

namespace Database\Factories\Catalog;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ProductVariant> */
class ProductVariantFactory extends Factory
{
    protected $model = ProductVariant::class;

    public function definition(): array
    {
        return [
            'sku' => 'TST-'.Str::upper(Str::random(8)),
            'option_signature' => 'default',
            'price' => Money::of(fake()->numberBetween(10000, 500000)),
            'is_default' => true,
        ];
    }
}
