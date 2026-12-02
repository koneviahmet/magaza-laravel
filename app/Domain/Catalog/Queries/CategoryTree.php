<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Queries;

use App\Domain\Catalog\Models\Category;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Menü için önbellekli kategori ağacı. Kategoriler değişince anahtar kendiliğinden değişir.
 */
final class CategoryTree
{
    /** @return list<array{id: int, name: string, url: string, children: list<array{id: int, name: string, url: string}>}> */
    public static function menu(): array
    {
        $version = Category::query()->withTrashed()->max('updated_at').':'.Category::query()->withTrashed()->count();
        $locale = app()->getLocale();

        return Cache::remember("category-menu:{$locale}:".md5($version), now()->addDay(), function (): array {
            $categories = Category::query()->where('is_active', true)->where('show_in_menu', true)->orderBy('_lft')->get();
            $byParent = $categories->groupBy(fn (Category $c): int => (int) $c->parent_id);

            return self::branch($byParent, 0);
        });
    }

    /**
     * @param  Collection<array-key, \Illuminate\Database\Eloquent\Collection<int, Category>>  $byParent
     * @return list<array{id: int, name: string, url: string, children: list<mixed>}>
     */
    private static function branch(Collection $byParent, int $parentId): array
    {
        return array_values(($byParent->get($parentId) ?? collect())->map(fn (Category $c): array => [
            'id' => $c->id,
            'name' => (string) $c->getTranslation('name', app()->getLocale()),
            'url' => route('store.category', $c->slug, absolute: false),
            'children' => self::branch($byParent, $c->id),
        ])->all());
    }

    /** @return list<array{name: string, url: string}> Ana sayfa → … → kategori */
    public static function breadcrumb(Category $category): array
    {
        return array_values(Category::query()->whereAncestorOrSelf($category)->orderBy('_lft')->get()
            ->map(fn (Category $c): array => ['name' => (string) $c->getTranslation('name', app()->getLocale()), 'url' => route('store.category', $c->slug)])
            ->all());
    }
}
