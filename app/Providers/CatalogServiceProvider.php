<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\Badge;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductReview;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Models\StockMovement;
use App\Policies\Catalog\CatalogPolicy;
use App\Policies\Catalog\StockMovementPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class CatalogServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach ([Category::class, Brand::class, Attribute::class, Product::class, ProductVariant::class, Badge::class, ProductReview::class] as $model) {
            Gate::policy($model, CatalogPolicy::class);
        }

        Gate::policy(StockMovement::class, StockMovementPolicy::class);
    }
}
