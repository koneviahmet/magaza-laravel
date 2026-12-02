<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Exceptions\CatalogRuleViolation;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Support\SlugGenerator;
use App\Support\Html\HtmlSanitizer;
use Illuminate\Support\Facades\DB;

/** Kategori kaydetme, taşıma ve silme kuralları. */
final class CategoryActions
{
    /** @param array<string, mixed> $data */
    public function save(array $data, ?Category $category = null): Category
    {
        return DB::transaction(function () use ($data, $category): Category {
            $category ??= new Category;
            $parentId = isset($data['parent_id']) && $data['parent_id'] !== '' ? (int) $data['parent_id'] : null;

            if ($category->exists && $parentId !== null) {
                $parent = Category::query()->find($parentId);

                if ($parentId === $category->id || ($parent instanceof Category && $parent->isDescendantOf($category))) {
                    throw CatalogRuleViolation::circularCategoryMove();
                }
            }

            $category->fill([
                'name' => $data['name'],
                'slug' => SlugGenerator::unique(filled($data['slug'] ?? null) ? (string) $data['slug'] : (string) $data['name'], Category::class, $category->id),
                'description' => HtmlSanitizer::clean($data['description'] ?? null),
                'meta_title' => $data['meta_title'] ?? null,
                'meta_description' => $data['meta_description'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'show_in_menu' => (bool) ($data['show_in_menu'] ?? true),
            ]);

            if ($parentId === null) {
                $category->exists ? ($category->parent_id !== null ? $category->saveAsRoot() : $category->save()) : $category->saveAsRoot();
            } elseif ($category->parent_id !== $parentId || ! $category->exists) {
                $category->appendToNode(Category::query()->findOrFail($parentId))->save();
            } else {
                $category->save();
            }

            return $category;
        });
    }

    public function delete(Category $category): void
    {
        if ($category->children()->exists()) {
            throw CatalogRuleViolation::categoryHasChildren();
        }

        if ($category->products()->exists()) {
            throw CatalogRuleViolation::categoryHasProducts();
        }

        $category->delete();
    }

    public function moveUp(Category $category): void
    {
        $category->up();
    }

    public function moveDown(Category $category): void
    {
        $category->down();
    }
}
