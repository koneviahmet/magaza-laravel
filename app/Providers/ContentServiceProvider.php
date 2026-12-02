<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Actions\MenuBuilder;
use App\Domain\Content\Actions\RecordSlugRedirectAction;
use App\Domain\Content\Models\Menu;
use App\Domain\Content\Models\MenuItem;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Models\Post;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

/**
 * İçerik altyapısı: katalog adresleri değişince otomatik 301, menü önbelleğinin tazelenmesi.
 */
class ContentServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $routes = [Product::class => 'store.product', Category::class => 'store.category', Brand::class => 'store.brand'];

        foreach ($routes as $model => $route) {
            $model::updated(function (Model $record) use ($route): void {
                if ($record->wasChanged('slug') && is_string($record->getOriginal('slug'))) {
                    resolve(RecordSlugRedirectAction::class)->handle(
                        route($route, $record->getOriginal('slug'), false),
                        route($route, $record->getAttribute('slug'), false),
                    );
                }
            });
        }

        // Menü bağlantıları sayfa/yazı/kategori yayın durumuna göre çözülür: bunlar değişince menü önbelleği yenilenir.
        foreach ([Menu::class, MenuItem::class, Page::class, Post::class, Category::class] as $model) {
            $model::saved(fn () => MenuBuilder::flush());
            $model::deleted(fn () => MenuBuilder::flush());
        }
    }
}
