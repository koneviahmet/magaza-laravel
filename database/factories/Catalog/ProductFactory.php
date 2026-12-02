<?php

declare(strict_types=1);

namespace Database\Factories\Catalog;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Shared\ValueObjects\Money;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $name = Str::title(fake()->unique()->word().' '.fake()->word().' '.fake()->word()).' Tesbih';

        return [
            'name' => ['tr' => $name],
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'status' => ProductStatus::Draft,
            'vat_rate' => 20,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (): array => ['status' => ProductStatus::Published, 'published_at' => now()->subDay()]);
    }

    /** Varsayılan varyantla (fiyat kuruş, stok doğrudan yazılır — test kurulumu için). */
    public function withDefaultVariant(int $price = 100000, int $stock = 5): static
    {
        return $this->afterCreating(function (Product $product) use ($price, $stock): void {
            $variant = ProductVariant::factory()->for($product)->create(['price' => Money::of($price), 'is_default' => true]);
            $variant->forceFill(['stock_quantity' => $stock])->save();
        });
    }
}
