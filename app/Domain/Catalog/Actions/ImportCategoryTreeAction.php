<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Support\SlugGenerator;
use Illuminate\Support\Facades\DB;

/**
 * Siteye özel kategori ağacını (sites/{code}/catalog/categories.php) yükler.
 * Kimlik slug'dır: var olan kategoriye dokunmaz (yönetimde yapılan düzenlemeler korunur), yalnızca eksikleri ekler.
 */
final readonly class ImportCategoryTreeAction
{
    public function __construct(private CategoryActions $categories) {}

    /**
     * @param  list<array<string, mixed>>  $tree  [{name, slug?, description?, meta_title?, meta_description?, children?: [...]}]
     * @return array{created: int, existing: int}
     */
    public function handle(array $tree): array
    {
        $stats = ['created' => 0, 'existing' => 0];

        DB::transaction(function () use ($tree, &$stats): void {
            $this->walk($tree, null, $stats);
        });

        return $stats;
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @param  array{created: int, existing: int}  $stats
     */
    private function walk(array $nodes, ?Category $parent, array &$stats): void
    {
        foreach ($nodes as $node) {
            $name = trim((string) ($node['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $slug = SlugGenerator::slugify(filled($node['slug'] ?? null) ? (string) $node['slug'] : $name);
            $category = Category::query()->where('slug', $slug)->first();

            if ($category instanceof Category) {
                $stats['existing']++;
            } else {
                $category = $this->categories->save([
                    'name' => $name,
                    'slug' => $slug,
                    'description' => $node['description'] ?? null,
                    'meta_title' => $node['meta_title'] ?? null,
                    'meta_description' => $node['meta_description'] ?? null,
                    'parent_id' => $parent?->id,
                ]);
                $stats['created']++;
            }

            $this->walk(array_values((array) ($node['children'] ?? [])), $category, $stats);
        }
    }
}
