<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Models;

use App\Domain\Shared\Concerns\HasLocalizedTranslations;
use Database\Factories\Catalog\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Kalnoy\Nestedset\NodeTrait;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property int|null $depth withDepth() ile
 * @property string $slug
 * @property bool $is_active
 *
 * @method static \Kalnoy\Nestedset\QueryBuilder query()
 */
#[Fillable(['parent_id', 'name', 'slug', 'description', 'meta_title', 'meta_description', 'is_active', 'show_in_menu'])]
class Category extends Model implements HasMedia
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory, HasLocalizedTranslations, InteractsWithMedia, LogsActivity, NodeTrait, SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'description', 'meta_title', 'meta_description'];

    protected $attributes = ['is_active' => true, 'show_in_menu' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'show_in_menu' => 'boolean'];
    }

    /**
     * Ağaç sırasıyla (soldan sağa) tüm kategoriler; her birinde `depth` dolu.
     * Nested set sınırlarından yığınla hesaplanır (tek sorgu).
     *
     * @return Collection<int, self>
     */
    public static function orderedWithDepth(): Collection
    {
        $stack = [];

        return self::query()->orderBy('_lft')->get()->map(function (self $category) use (&$stack): self {
            while ($stack !== [] && end($stack) < $category->getLft()) {
                array_pop($stack);
            }

            $category->depth = count($stack);
            $stack[] = $category->getRgt();

            return $category;
        })->values();
    }

    /**
     * "— — Damla Kehribar" biçiminde girintili seçenekler.
     *
     * @param  list<int>  $exclude
     * @return array<int, string>
     */
    public static function indentedOptions(array $exclude = []): array
    {
        return self::orderedWithDepth()
            ->reject(fn (self $c): bool => in_array($c->id, $exclude, true))
            ->mapWithKeys(fn (self $c): array => [$c->id => str_repeat('— ', (int) $c->depth).$c->getTranslation('name', app()->getLocale())])
            ->all();
    }

    /** @return BelongsToMany<Product, $this> */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)->withPivot('position');
    }

    /** @return BelongsToMany<Attribute, $this> */
    public function filterAttributes(): BelongsToMany
    {
        return $this->belongsToMany(Attribute::class, 'category_attribute')->withPivot('position')->orderByPivot('position');
    }

    public function registerMediaCollections(): void
    {
        // SVG kapalı (betik içerebilir).
        $this->addMediaCollection('image')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
        $this->addMediaCollection('banner')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('catalog')->logOnly(['name', 'slug', 'parent_id', 'is_active'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    protected static function newFactory(): CategoryFactory
    {
        return CategoryFactory::new();
    }
}
