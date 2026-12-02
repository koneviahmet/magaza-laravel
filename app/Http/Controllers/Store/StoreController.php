<?php

declare(strict_types=1);

namespace App\Http\Controllers\Store;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Queries\CategoryTree;
use App\Domain\Catalog\Queries\ProductQuery;
use App\Domain\Catalog\Queries\ProductRecommendations;
use App\Domain\Customer\Models\Customer;
use App\Domain\Shared\ValueObjects\Money;
use App\Http\Controllers\Controller;
use App\Support\Theme\ThemeManager;
use App\View\Data\Image;
use App\View\Data\ProductCard;
use App\View\Data\ProductPage;
use App\View\Data\Seo;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Throwable;

/**
 * Mağaza önyüzü. Görünümler her zaman aktif temadan (theme::) gelir.
 */
class StoreController extends Controller
{
    public function home(ThemeManager $themes): View
    {
        $allowed = $themes->homeSectionTypes();
        $sections = array_values(array_filter($themes->homeLayout(), fn (array $s): bool => in_array($s['type'], $allowed, true)));

        return view('theme::pages.home', [
            'sections' => $sections,
            'seo' => Seo::make(),
        ]);
    }

    public function category(Request $request, string $slug): View
    {
        $category = Category::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();
        $name = (string) $category->getTranslation('name', app()->getLocale());

        $parent = $category->parent_id !== null ? Category::query()->whereKey($category->parent_id)->value('slug') : null;

        return view()->first(ThemeManager::hierarchy(['templates.category-'.$category->slug, ...($parent !== null ? ['templates.category-'.$parent] : []), 'pages.category']), [
            'category' => $category,
            'title' => $name,
            'description' => $category->getTranslation('description', app()->getLocale()) ?: null,
            'breadcrumb' => CategoryTree::breadcrumb($category),
            'children' => $category->children()->where('is_active', true)->orderBy('_lft')->get(),
            ...$this->listing($request, (new ProductQuery)->inCategory($category), $category),
            'seo' => Seo::make($category->getTranslation('meta_title', app()->getLocale()) ?: $name, $category->getTranslation('meta_description', app()->getLocale()) ?: null),
        ]);
    }

    public function brand(Request $request, string $slug): View
    {
        $brand = Brand::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();

        return view()->first(ThemeManager::hierarchy(['templates.brand-'.$brand->slug, 'pages.category']), [
            'category' => null,
            'title' => $brand->name,
            'description' => $brand->getTranslation('description', app()->getLocale()) ?: null,
            'breadcrumb' => [['name' => $brand->name, 'url' => route('store.brand', $brand->slug)]],
            'children' => collect(),
            ...$this->listing($request, (new ProductQuery)->brand($brand->id)),
            'seo' => Seo::make($brand->name),
        ]);
    }

    public function search(Request $request): View
    {
        $term = mb_substr(trim((string) $request->string('q')), 0, 100);
        $seo = Seo::make($term !== '' ? __('":q" için sonuçlar', ['q' => $term]) : __('Tüm ürünler'));
        $seo->noindex = $term !== '';

        return view('theme::pages.category', [
            'category' => null,
            'title' => $term !== '' ? __('":q" için sonuçlar', ['q' => $term]) : __('Tüm ürünler'),
            'description' => null,
            'breadcrumb' => [],
            'children' => collect(),
            'term' => $term,
            ...$this->listing($request, (new ProductQuery)->search($term)),
            'seo' => $seo,
        ]);
    }

    public function product(string $slug): View
    {
        $product = Product::query()->visible()->where('slug', $slug)->firstOrFail();
        $page = ProductPage::fromProduct($product);

        $recommendations = resolve(ProductRecommendations::class);
        $related = $recommendations->related($product);
        $upSell = $recommendations->upSell($product);

        $seo = Seo::make(
            $product->getTranslation('meta_title', app()->getLocale()) ?: $page->card->name,
            $product->getTranslation('meta_description', app()->getLocale()) ?: $page->shortDescription,
        );
        $seo->type = 'product';
        $seo->image = $page->images[0]->url ?? $seo->image;
        $seo->jsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $page->card->name,
            'sku' => $product->defaultVariant?->sku,
            'image' => array_map(fn (Image $i): string => $i->url, $page->images),
            'description' => $page->shortDescription,
            'brand' => $page->brand ? ['@type' => 'Brand', 'name' => $page->brand] : null,
            'offers' => [
                '@type' => 'Offer',
                'priceCurrency' => store()->currency()->value,
                'price' => $product->min_price?->toDecimal(),
                'availability' => $product->in_stock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'url' => url()->current(),
            ],
        ];

        $customer = auth('customer')->user();

        $primary = $product->primary_category_id !== null ? Category::query()->whereKey($product->primary_category_id)->value('slug') : null;

        return view()->first(ThemeManager::hierarchy(['templates.product-'.$product->slug, ...($primary !== null ? ['templates.product-cat-'.$primary] : []), 'pages.product']), [
            'product' => $page,
            'inWishlist' => $customer instanceof Customer && $customer->wishlist()->where('product_id', $product->id)->exists(),
            'related' => $related->map(fn (Product $p): ProductCard => ProductCard::fromProduct($p))->all(),
            'upSell' => $upSell->map(fn (Product $p): ProductCard => ProductCard::fromProduct($p))->all(),
            'seo' => $seo,
        ]);
    }

    /** @return array<string, mixed> */
    private function listing(Request $request, ProductQuery $query, ?Category $category = null): array
    {
        $filters = [];
        foreach ((array) $request->query('f', []) as $code => $values) {
            if (is_string($code) && preg_match('/^[a-z][a-z0-9_]*$/', $code)) {
                $filters[$code] = array_values(array_filter(array_map(strval(...), (array) $values), fn (string $v): bool => (bool) preg_match('/^[a-z0-9-]{1,100}$/', $v)));
            }
        }

        $sort = array_key_exists((string) $request->query('sirala'), ProductQuery::SORTS) ? (string) $request->query('sirala') : 'onerilen';
        $min = $this->money($request->query('min'));
        $max = $this->money($request->query('max'));

        $products = $query->filters($filters)->priceBetween($min, $max)->inStockOnly($request->boolean('stokta'))->sort($sort)->paginate();

        return [
            'products' => $products->through(fn (Product $p): ProductCard => ProductCard::fromProduct($p)),
            'facets' => ProductQuery::facets($category),
            'activeFilters' => $filters,
            'sort' => $sort,
            'sorts' => ProductQuery::SORTS,
            'priceMin' => $request->query('min'),
            'priceMax' => $request->query('max'),
        ];
    }

    private function money(mixed $value): ?int
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Money::parse(str_contains($value, ',') ? $value : $value.',00', store()->currency())->amount;
        } catch (Throwable) {
            return null;
        }
    }
}
