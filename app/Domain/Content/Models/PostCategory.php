<?php

declare(strict_types=1);

namespace App\Domain\Content\Models;

use App\Domain\Shared\Concerns\HasLocalizedTranslations;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property int $id @property string $slug */
#[Fillable(['name', 'slug', 'sort_order'])]
class PostCategory extends Model
{
    use HasLocalizedTranslations;

    /** @var list<string> */
    public array $translatable = ['name'];

    /** @return HasMany<Post, $this> */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function url(): string
    {
        return route('store.blog.category', $this->slug);
    }
}
